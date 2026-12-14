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

$vm_ids = $_POST['vm_ids'] ?? [];
$student_id = (int)$_POST['student_id'];

if (empty($vm_ids) || !$student_id) {
    echo json_encode(['success' => false, 'message' => 'Données manquantes']);
    exit;
}

$success_count = 0;
$error_count = 0;

foreach ($vm_ids as $vm_id) {
    $vm_id = (int)$vm_id;
    
    // Vérifier que la VM appartient au professeur et n'est pas déjà assignée
    $check_sql = "SELECT vi.id FROM vm_instances vi
                 JOIN requests r ON vi.request_id = r.id
                 LEFT JOIN assignments a ON vi.id = a.vm_instance_id
                 WHERE vi.id = ? AND r.requester_id = ? AND a.id IS NULL";
    
    if ($check_stmt = $mysqli->prepare($check_sql)) {
        $check_stmt->bind_param("ii", $vm_id, $_SESSION['user_id']);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            // Assigner la VM
            $assign_sql = "INSERT INTO assignments (vm_instance_id, student_id, assigned_by) VALUES (?, ?, ?)";
            if ($assign_stmt = $mysqli->prepare($assign_sql)) {
                $assign_stmt->bind_param("iii", $vm_id, $student_id, $_SESSION['user_id']);
                if ($assign_stmt->execute()) {
                    $success_count++;
                } else {
                    $error_count++;
                }
                $assign_stmt->close();
            }
        } else {
            $error_count++;
        }
        $check_stmt->close();
    }
}

if ($success_count > 0) {
    echo json_encode(['success' => true, 'message' => $success_count . ' VM(s) assignée(s) avec succès']);
} else {
    echo json_encode(['success' => false, 'message' => 'Aucune VM n\'a pu être assignée']);
}
?>
