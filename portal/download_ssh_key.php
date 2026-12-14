<?php
session_start();
require_once 'includes/db_connect.php';
require_once 'includes/functions.php';

// V�rifier que l'utilisateur est connect�
if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    die('Acc�s refus�');
}

$vm_id = (int)$_GET['vm_id'];
$key_type = $_GET['type'] === 'public' ? 'public' : 'private';
// Vérifier que l'utilisateur a accès à cette VM ET que les clés sont prêtes
$sql = "SELECT vi.*, r.requester_id, a.student_id 
        FROM vm_instances vi 
        JOIN requests r ON vi.request_id = r.id 
        LEFT JOIN assignments a ON vi.id = a.vm_instance_id 
        WHERE vi.id = ?";

$has_access = false;
$vm_ready = false;

if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $vm_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $vm = $result->fetch_assoc();
    $stmt->close();
    
    if ($vm) {
        // Vérifier l'accès
        if ($_SESSION['role'] === 'admin') {
            $has_access = true;
        } elseif ($vm['requester_id'] == $_SESSION['user_id']) {
            $has_access = true;
        } elseif ($vm['student_id'] == $_SESSION['user_id']) {
            $has_access = true;
        }
        
        // Vérifier que la VM est prête ET que les clés existent
        $vm_ready = ($vm['status'] === 'active' && 
                    !empty($vm['ssh_private_key_path']) && 
                    !empty($vm['ssh_public_key_path']));
    }
}

if (!$has_access) {
    http_response_code(403);
    die('Accès refusé à cette VM');
}

if (!$vm_ready) {
    http_response_code(404);
    die('VM non prête ou clés SSH non générées. Statut: ' . ($vm['status'] ?? 'inconnu'));
}

// R�cup�rer le contenu de la cl�
$key_data = get_ssh_key_content($vm_id, $key_type);

if ($key_data) {
    // D�finir les headers pour le t�l�chargement
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $key_data['filename'] . '"');
    header('Content-Length: ' . strlen($key_data['content']));
    
    echo $key_data['content'];
} else {
    http_response_code(404);
    die('Cl� SSH non trouv�e');
}
?>
