<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

header('Content-Type: application/json');

check_login('professor');

if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$vm_id = (int)$input['vm_id'];

if (!$vm_id) {
    echo json_encode(['success' => false, 'message' => 'ID VM manquant']);
    exit;
}

// Vérifier que la VM appartient au professeur
$check_sql = "SELECT a.id FROM assignments a
              JOIN vm_instances vi ON a.vm_instance_id = vi.id
              JOIN requests r ON vi.request_id = r.id
              WHERE vi.id = ? AND r.requester_id = ?";

if ($check_stmt = $mysqli->prepare($check_sql)) {
    $check_stmt->bind_param("ii", $vm_id, $_SESSION['user_id']);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        // Supprimer l'assignation
        $delete_sql = "DELETE FROM assignments WHERE vm_instance_id = ?";
        if ($delete_stmt = $mysqli->prepare($delete_sql)) {
            $delete_stmt->bind_param("i", $vm_id);
            if ($delete_stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'VM désassignée avec succès']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Erreur lors de la désassignation']);
            }
            $delete_stmt->close();
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'VM non trouvée ou non autorisée']);
    }
    $check_stmt->close();
} else {
    echo json_encode(['success' => false, 'message' => 'Erreur de base de données']);
}
?>
