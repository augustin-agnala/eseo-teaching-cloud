<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

header('Content-Type: application/json');
check_login('student');

$input = json_decode(file_get_contents('php://input'), true);
$vm_id = (int)$input['vm_id'];
$reason = sanitize_input($input['reason']);

// Vérifier que la VM appartient à l'étudiant
$sql = "SELECT r.requester_id FROM vm_instances vi 
        JOIN requests r ON vi.request_id = r.id 
        WHERE vi.id = ? AND r.requester_id = ? AND r.purpose = 'personal'";

if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("ii", $vm_id, $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        // Marquer la demande de suppression
        $sql = "UPDATE requests SET deletion_requested = TRUE, deletion_reason = ? 
                WHERE id = (SELECT request_id FROM vm_instances WHERE id = ?)";
        if ($stmt2 = $mysqli->prepare($sql)) {
            $stmt2->bind_param("si", $reason, $vm_id);
            $stmt2->execute();
            echo json_encode(['success' => true]);
            $stmt2->close();
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'VM non trouvée']);
    }
    $stmt->close();
}
?>
