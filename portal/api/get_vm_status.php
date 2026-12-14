<?php
require_once '../includes/db_connect.php';

header('Content-Type: application/json');

$request_id = (int)$_GET['request_id'];

if (!$request_id) {
    echo json_encode(['error' => 'Request ID manquant']);
    exit;
}

$sql = "SELECT id, name, status, ip_address, error_message,
               CASE WHEN ssh_private_key_path IS NOT NULL AND ssh_private_key_path != '' THEN true ELSE false END as ssh_keys_ready
        FROM vm_instances 
        WHERE request_id = ?";

$vms = [];
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $request_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($vm = $result->fetch_assoc()) {
        $vms[] = $vm;
    }
    $stmt->close();
}

$all_deployed = true;
foreach ($vms as $vm) {
    if ($vm['status'] !== 'active') {
        $all_deployed = false;
        break;
    }
}

echo json_encode([
    'vms' => $vms,
    'all_deployed' => $all_deployed,
    'timestamp' => time()
]);
?>
