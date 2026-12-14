<?php
// Version avec authentification simplifiée pour debug

// Désactiver l'affichage des erreurs PHP
error_reporting(0);
ini_set('display_errors', 0);

// Définir le header JSON immédiatement
header('Content-Type: application/json');

// Fonction de debug sécurisée
function debug_log($message) {
    if (defined('DEBUG_MODE') && DEBUG_MODE) {
        file_put_contents("/tmp/deletion_debug.log", date('Y-m-d H:i:s') . " - $message\n", FILE_APPEND);
    }
}

// Activer le debug seulement si nécessaire
define('DEBUG_MODE', true);

debug_log("Script démarré");

// Démarrer la session
session_start();

// Vérifier la méthode HTTP en premier
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    debug_log("Méthode non POST");
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée']);
    exit;
}

// Vérifier l'existence des fichiers
if (!file_exists('../includes/db_connect.php')) {
    debug_log("db_connect.php non trouvé");
    echo json_encode(['success' => false, 'message' => 'Erreur de configuration serveur']);
    exit;
}

// Inclure les fichiers nécessaires
require_once '../includes/db_connect.php';

// Vérifier la connexion à la base de données
if (!isset($mysqli) || $mysqli->connect_error) {
    debug_log("Erreur connexion DB: " . ($mysqli->connect_error ?? 'Variable mysqli non définie'));
    echo json_encode(['success' => false, 'message' => 'Erreur de connexion à la base de données']);
    exit;
}

// AUTHENTIFICATION SIMPLIFIÉE - TEMPORAIRE POUR DEBUG
$user_id = 1; // Forcer l'ID utilisateur à 1 pour le test
if (isset($_SESSION['user_id']) && !empty($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];
    debug_log("Utilisation de user_id depuis session: " . $user_id);
} else {
    debug_log("Session vide, utilisation de user_id par défaut: " . $user_id);
}

// Récupérer et valider les données
$input_raw = file_get_contents('php://input');
debug_log("Input raw: $input_raw");

if (empty($input_raw)) {
    debug_log("Données vides");
    echo json_encode(['success' => false, 'message' => 'Aucune donnée reçue']);
    exit;
}

$input = json_decode($input_raw, true);

if (json_last_error() !== JSON_ERROR_NONE) {
    debug_log("Erreur JSON: " . json_last_error_msg());
    echo json_encode(['success' => false, 'message' => 'Données JSON invalides: ' . json_last_error_msg()]);
    exit;
}

// Valider les paramètres
$vm_id = isset($input['vm_id']) ? (int)$input['vm_id'] : 0;
$reason = isset($input['reason']) ? trim($input['reason']) : '';

debug_log("vm_id=$vm_id, user_id=" . $user_id . ", reason_length=" . strlen($reason));

if ($vm_id <= 0) {
    debug_log("vm_id invalide");
    echo json_encode(['success' => false, 'message' => 'ID VM invalide']);
    exit;
}

if (empty($reason)) {
    debug_log("Raison vide");
    echo json_encode(['success' => false, 'message' => 'Raison de suppression requise']);
    exit;
}

// Étape 1 : Récupérer le request_id et vérifier les permissions (avec user_id simplifié)
$sql = "SELECT r.id, r.deletion_requested, vi.name as vm_name
        FROM requests r 
        JOIN vm_instances vi ON r.id = vi.request_id 
        WHERE vi.id = ? AND r.requester_id = ? AND vi.status = 'active'";

$request_id = null;
$vm_name = '';
$already_requested = false;

if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("ii", $vm_id, $user_id);
    
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            $request_id = $row['id'];
            $vm_name = $row['vm_name'];
            $already_requested = ($row['deletion_requested'] == 1);
            debug_log("request_id trouvé: $request_id, vm_name: $vm_name, already_requested: " . ($already_requested ? 'oui' : 'non'));
        } else {
            debug_log("Aucun request_id trouvé pour vm_id=$vm_id et user_id=" . $user_id);
            
            // Debug supplémentaire : lister toutes les VM pour cet utilisateur
            $debug_sql = "SELECT vi.id, vi.name, r.requester_id FROM vm_instances vi JOIN requests r ON vi.request_id = r.id WHERE r.requester_id = ?";
            if ($debug_stmt = $mysqli->prepare($debug_sql)) {
                $debug_stmt->bind_param("i", $user_id);
                $debug_stmt->execute();
                $debug_result = $debug_stmt->get_result();
                debug_log("VM pour user_id $user_id:");
                while ($debug_row = $debug_result->fetch_assoc()) {
                    debug_log("  - VM ID: " . $debug_row['id'] . ", Name: " . $debug_row['name']);
                }
                $debug_stmt->close();
            }
        }
    } else {
        debug_log("Erreur exécution SELECT: " . $stmt->error);
    }
    $stmt->close();
} else {
    debug_log("Erreur préparation SELECT: " . $mysqli->error);
    echo json_encode(['success' => false, 'message' => 'Erreur serveur lors de la vérification']);
    exit;
}

if (!$request_id) {
    echo json_encode(['success' => false, 'message' => 'VM non trouvée, non autorisée ou déjà supprimée']);
    exit;
}

if ($already_requested) {
    echo json_encode(['success' => false, 'message' => 'Une demande de suppression est déjà en cours pour cette VM']);
    exit;
}

// Étape 2 : Enregistrer la demande de suppression
$sql = "UPDATE requests 
        SET deletion_requested = 1, 
            deletion_reason = ?,
            updated_at = NOW()
        WHERE id = ? AND deletion_requested = 0";

if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("si", $reason, $request_id);
    
    if ($stmt->execute()) {
        $affected = $stmt->affected_rows;
        debug_log("Lignes affectées: $affected");

        if ($affected > 0) {
            debug_log("Demande de suppression enregistrée avec succès");
            
            // Optionnel : log de l'action pour audit
            $audit_sql = "INSERT INTO deletion_requests_log (vm_id, request_id, requester_id, reason, requested_at) 
                         VALUES (?, ?, ?, ?, NOW())";
            if ($audit_stmt = $mysqli->prepare($audit_sql)) {
                $audit_stmt->bind_param("iiis", $vm_id, $request_id, $user_id, $reason);
                $audit_stmt->execute();
                $audit_stmt->close();
            }
            
            echo json_encode([
                'success' => true, 
                'message' => 'Demande de suppression enregistrée avec succès pour la VM ' . $vm_name
            ]);
        } else {
            debug_log("Aucune ligne modifiée - possible race condition");
            echo json_encode(['success' => false, 'message' => 'Demande de suppression déjà en cours']);
        }
    } else {
        debug_log("Erreur exécution UPDATE: " . $stmt->error);
        echo json_encode(['success' => false, 'message' => 'Erreur lors de l\'enregistrement']);
    }
    $stmt->close();
} else {
    debug_log("Erreur préparation UPDATE: " . $mysqli->error);
    echo json_encode(['success' => false, 'message' => 'Erreur serveur lors de la mise à jour']);
}

debug_log("Script terminé avec succès");
?>