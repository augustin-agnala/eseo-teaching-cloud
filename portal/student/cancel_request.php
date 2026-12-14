<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

header('Content-Type: application/json');
check_login('student');

$input = json_decode(file_get_contents('php://input'), true);
$request_id = (int)$input['request_id'];

// Vérifier que la demande appartient à l'étudiant et est en attente
$sql = "SELECT id FROM requests WHERE id = ? AND requester_id = ? AND status = 'pending'";
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("ii", $request_id, $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        // Supprimer la demande et ses services associés
        $mysqli->begin_transaction();
        try {
            $sql1 = "DELETE FROM request_services WHERE request_id = ?";
            $stmt1 = $mysqli->prepare($sql1);
            $stmt1->bind_param("i", $request_id);
            $stmt1->execute();
            
            $sql2 = "DELETE FROM requests WHERE id = ?";
            $stmt2 = $mysqli->prepare($sql2);
            $stmt2->bind_param("i", $request_id);
            $stmt2->execute();
            
            $mysqli->commit();
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            $mysqli->rollback();
            echo json_encode(['success' => false, 'message' => 'Erreur lors de l\'annulation']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Demande non trouvée ou non annulable']);
    }
    $stmt->close();
}
?>
