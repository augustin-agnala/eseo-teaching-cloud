<?php
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

header('Content-Type: application/json');

// Par celle-ci (pour accepter HEAD en plus de POST)
if (!in_array($_SERVER['REQUEST_METHOD'], ['POST', 'HEAD'])) {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// Ajouter cette condition pour les requêtes HEAD
if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
    http_response_code(200);
    exit;
}

// Vérifier l'authentification (token secret)
$headers = getallheaders();
$auth_token = $headers['Authorization'] ?? '';
$expected_token = 'Bearer ' . VM_WEBHOOK_TOKEN;

if (VM_WEBHOOK_TOKEN === '' || !hash_equals($expected_token, $auth_token)) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// Récupérer les données JSON
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON']);
    exit;
}

// Valider les données requises
$required_fields = ['vm_name', 'status', 'request_id'];
foreach ($required_fields as $field) {
    if (!isset($input[$field])) {
        http_response_code(400);
        echo json_encode(['error' => "Missing field: $field"]);
        exit;
    }
}

$vm_name = $input['vm_name'];
$status = $input['status']; // 'running', 'failed', 'stopped', etc.
$request_id = (int)$input['request_id'];
$ip_address = $input['ip_address'] ?? null;
$error_message = $input['error_message'] ?? null;
$ssh_keys_ready = $input['ssh_keys_ready'] ?? false;

// Log pour debug
error_log("Webhook reçu: VM=$vm_name, Status=$status, Request=$request_id");

// Mettre à jour la VM dans la base de données
$vm_status = ($status === 'running') ? 'active' : ($status === 'failed' ? 'error' : $status);

$sql = "UPDATE vm_instances SET 
        status = ?, 
        ip_address = ?, 
        error_message = ?,
        deployed_at = CASE WHEN ? = 'active' THEN NOW() ELSE deployed_at END
        WHERE name = ? AND request_id = ?";

if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("sssssi", $vm_status, $ip_address, $error_message, $vm_status, $vm_name, $request_id);
    $stmt->execute();
    $stmt->close();
}

// Si les clés SSH sont prêtes, mettre à jour les chemins
if ($ssh_keys_ready && $status === 'running') {
    $private_key_path = SSH_KEYS_PATH . $vm_name . '_private_key';
    $public_key_path = SSH_KEYS_PATH . $vm_name . '_public_key';
    
    $sql = "UPDATE vm_instances SET ssh_private_key_path = ?, ssh_public_key_path = ? WHERE name = ? AND request_id = ?";
    if ($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("sssi", $private_key_path, $public_key_path, $vm_name, $request_id);
        $stmt->execute();
        $stmt->close();
    }
}

// Vérifier si toutes les VM de la demande sont prêtes
$sql = "SELECT COUNT(*) as total, 
               SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
               SUM(CASE WHEN status = 'error' THEN 1 ELSE 0 END) as failed
        FROM vm_instances WHERE request_id = ?";

if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $request_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats = $result->fetch_assoc();
    $stmt->close();
    
    // Mettre à jour le statut de la demande
    if ($stats['active'] == $stats['total']) {
        // Toutes les VM sont actives
        $sql = "UPDATE requests SET status = 'deployed', deployed_at = NOW() WHERE id = ?";
        error_log("Toutes les VM de la demande $request_id sont actives - statut: deployed");
    } elseif ($stats['failed'] > 0) {
        // Au moins une VM a échoué
        $sql = "UPDATE requests SET status = 'approved' WHERE id = ?";
        error_log("Échec détecté pour la demande $request_id - retour au statut approved");
    } else {
        // Encore en cours
        $sql = "UPDATE requests SET status = 'provisioning' WHERE id = ?";
    }
    
    if ($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $request_id);
        $stmt->execute();
        $stmt->close();
    }
}

echo json_encode([
    'success' => true,
    'message' => 'VM status updated',
    'vm_name' => $vm_name,
    'new_status' => $vm_status
]);
?>
