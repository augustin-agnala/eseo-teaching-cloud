<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('admin');

$request_id = (int)$_GET['request_id'];

// Récupérer le chemin du fichier JSON
$sql = "SELECT json_file_path FROM requests WHERE id = ?";
$json_path = null;

if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $request_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $json_path = $row['json_file_path'] ?? null;
    $stmt->close();
}

if (!$json_path || !file_exists($json_path)) {
    die('Fichier JSON non trouvé');
}

// Lire et afficher le contenu JSON
$json_content = file_get_contents($json_path);
$json_data = json_decode($json_content, true);

header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: inline; filename="vm_config_request_' . $request_id . '.json"');

echo json_encode($json_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
?>
