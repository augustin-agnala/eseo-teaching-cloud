<?php

ini_set('session.cookie_httponly', 1);
ini_set('session.use_strict_mode', 1);
session_name('PHPSESSID'); // Nom de session standard
session_start();

// Debug de session pour diagnostic (à retirer en production)
if (isset($_GET['debug_session'])) {
    echo "<pre>";
    echo "Session ID: " . session_id() . "\n";
    echo "Session data: " . print_r($_SESSION, true);
    echo "Cookies: " . print_r($_COOKIE, true);
    echo "</pre>";
    exit;
}

require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('professor');

// Récupérer les demandes approuvées avec VM déployées
$deployed_requests = [];
$sql = "SELECT r.id, r.purpose, r.quantity, r.created_at, r.approved_at,
               c.name as course_name, c.code as course_code,
               vt.name as vm_type_name,
               COUNT(vi.id) as deployed_count
        FROM requests r
        LEFT JOIN courses c ON r.course_id = c.id
        LEFT JOIN vm_types vt ON r.vm_type_id = vt.id
        LEFT JOIN vm_instances vi ON r.id = vi.request_id AND vi.status = 'active'
        WHERE r.requester_id = ? AND r.status IN ('approved', 'deployed')
        GROUP BY r.id
        ORDER BY r.created_at DESC";

if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($request = $result->fetch_assoc()) {
        $deployed_requests[] = $request;
    }
    $stmt->close();
}

// Vérifier si des VM ont été supprimées récemment
$sql = "SELECT name FROM vm_instances WHERE status = 'terminated' AND request_id IN (
    SELECT id FROM requests WHERE requester_id = ?
)";
$stmt = $mysqli->prepare($sql);
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$result = $stmt->get_result();
$terminated_vms = [];
while ($row = $result->fetch_assoc()) {
    $terminated_vms[] = $row['name'];
}
$stmt->close();

// Récupérer toutes les VM actives du professeur pour affichage rapide (actions)
$all_vms = [];
$sql = "SELECT vi.*, r.ssh_access_blocked
        FROM vm_instances vi
        JOIN requests r ON vi.request_id = r.id
        WHERE r.requester_id = ? AND vi.status = 'active'
        ORDER BY vi.created_at DESC";
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $all_vms[] = $row;
    }
    $stmt->close();
}

// Récupérer les statistiques
$stats = [
    'total_vms' => 0,
    'assigned_vms' => 0,
    'unassigned_vms' => 0
];
$sql = "SELECT 
            COUNT(vi.id) as total_vms,
            COUNT(a.id) as assigned_vms
        FROM vm_instances vi
        JOIN requests r ON vi.request_id = r.id
        LEFT JOIN assignments a ON vi.id = a.vm_instance_id
        WHERE r.requester_id = ? AND vi.status = 'active'";
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stats['total_vms'] = $row['total_vms'];
    $stats['assigned_vms'] = $row['assigned_vms'];
    $stats['unassigned_vms'] = $stats['total_vms'] - $stats['assigned_vms'];
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes VM - Professeur</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-chalkboard-teacher"></i> Professeur Panel</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt"></i> Déconnexion</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <h2><i class="fas fa-server"></i> Mes Machines Virtuelles</h2>
                <?php if (!empty($terminated_vms)): ?>
                    <div class="alert alert-warning">
                        Les VM suivantes ont été supprimées par l'administrateur :
                        <?php echo implode(', ', $terminated_vms); ?>
                    </div>
                <?php endif; ?>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active">Mes VM</li>
                    </ol>
                </nav>
            </div>
        </div>

        <!-- Statistiques -->
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="card stats-card bg-primary text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['total_vms']; ?></h3>
                        <p class="mb-0"><i class="fas fa-server"></i> VM Totales</p>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card stats-card bg-success text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['assigned_vms']; ?></h3>
                        <p class="mb-0"><i class="fas fa-user-check"></i> VM Assignées</p>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card stats-card bg-warning text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['unassigned_vms']; ?></h3>
                        <p class="mb-0"><i class="fas fa-user-times"></i> VM Non assignées</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Actions rapides -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <a href="request.php" class="btn btn-success">
                            <i class="fas fa-plus"></i> Nouvelle demande
                        </a>
                        <a href="my_requests.php" class="btn btn-info">
                            <i class="fas fa-list"></i> Voir mes demandes
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Liste rapide des VM déployées (avec actions) -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header"><strong>Actions rapides sur mes VM actives</strong></div>
                    <div class="card-body">
                        <div class="row">
                            <?php foreach ($all_vms as $vm): ?>
                                <div class="col-md-6 col-lg-4 mb-3">
                                    <div class="card">
                                        <div class="card-body">
                                            <strong><?php echo htmlspecialchars($vm['name']); ?></strong>
                                            <br>
                                            <span class="text-muted">IP : <?php echo htmlspecialchars($vm['ip_address']); ?></span>
                                            <div class="btn-group w-100 mb-2 mt-2" role="group">
                                                <a href="vm_details.php?id=<?php echo $vm['id']; ?>" class="btn btn-sm btn-primary">
                                                    <i class="fas fa-eye"></i> Détails & Monitoring
                                                </a>
                                                <?php if (!$vm['ssh_access_blocked'] && $vm['status'] == 'active'): ?>
                                                    <a href="../download_ssh_key.php?vm_id=<?php echo $vm['id']; ?>&type=private" class="btn btn-sm btn-success">
                                                        <i class="fas fa-download"></i> SSH
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                            <button class="btn btn-sm btn-danger w-100" onclick="requestDeletion(<?php echo $vm['id']; ?>)">
                                                <i class="fas fa-trash"></i> Demander suppression
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            <?php if (empty($all_vms)): ?>
                                <div class="col-12 text-center text-muted">Aucune VM active</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Liste des demandes avec VM -->
        <div class="row">
            <div class="col-12">
                <?php if (empty($deployed_requests)): ?>
                    <div class="alert alert-info text-center">
                        <i class="fas fa-info-circle fa-3x mb-3"></i>
                        <h4>Aucune VM déployée</h4>
                        <p>Vous n'avez pas encore de machines virtuelles déployées.</p>
                        <a href="request.php" class="btn btn-primary">
                            <i class="fas fa-plus"></i> Faire une demande
                        </a>
                    </div>
                <?php else: ?>
                    <?php foreach ($deployed_requests as $request): ?>
                        <div class="card mb-4">
                            <div class="card-header">
                                <div class="row align-items-center">
                                    <div class="col-md-8">
                                        <h5 class="mb-0">
                                            <i class="fas fa-<?php echo $request['purpose'] == 'course' ? 'book' : 'user'; ?>"></i>
                                            <?php if ($request['purpose'] == 'course'): ?>
                                                <?php echo htmlspecialchars($request['course_name']); ?> 
                                                (<?php echo htmlspecialchars($request['course_code']); ?>)
                                            <?php else: ?>
                                                VM Personnelles
                                            <?php endif; ?>
                                        </h5>
                                        <small class="text-muted">
                                            Demande #<?php echo $request['id']; ?> - 
                                            <?php echo htmlspecialchars($request['vm_type_name'] ?: 'Configuration personnalisée'); ?> - 
                                            <?php echo $request['deployed_count']; ?>/<?php echo $request['quantity']; ?> VM déployées
                                        </small>
                                    </div>
                                    <div class="col-md-4 text-end">
                                        <a href="view_vms.php?request_id=<?php echo $request['id']; ?>" 
                                           class="btn btn-primary">
                                            <i class="fas fa-eye"></i> Voir les VM
                                        </a>
                                        <?php if ($request['purpose'] == 'course'): ?>
                                            <a href="assign_vm.php?request_id=<?php echo $request['id']; ?>" 
                                               class="btn btn-success">
                                                <i class="fas fa-user-plus"></i> Assigner
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <p><strong>Créée le:</strong> <?php echo date('d/m/Y H:i', strtotime($request['created_at'])); ?></p>
                                        <?php if ($request['approved_at']): ?>
                                            <p><strong>Approuvée le:</strong> <?php echo date('d/m/Y H:i', strtotime($request['approved_at'])); ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-md-6">
                                        <p><strong>VM demandées:</strong> <?php echo $request['quantity']; ?></p>
                                        <p><strong>VM déployées:</strong> <?php echo $request['deployed_count']; ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Modal suppression -->
    <div class="modal fade" id="deletionModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="deletionForm">
                    <div class="modal-header">
                        <h5 class="modal-title">Demander la suppression de VM</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="vm_id_to_delete">
                        <div class="mb-3">
                            <label class="form-label">Raison de la suppression :</label>
                            <textarea id="deletion_reason" class="form-control" rows="3" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="btn btn-danger">Demander la suppression</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal suppression (à ajouter si tu utilises le JS pour la demande de suppression) -->

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function requestDeletion(vmId) {
            document.getElementById('vm_id_to_delete').value = vmId;
            const modal = new bootstrap.Modal(document.getElementById('deletionModal'));
            modal.show();
        }

        document.getElementById('deletionForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const vmId = document.getElementById('vm_id_to_delete').value;
            const reason = document.getElementById('deletion_reason').value;

            if (!reason.trim()) {
                alert('Veuillez saisir une raison pour la suppression');
                return;
            }

            // Désactiver le bouton pendant la requête
            const submitBtn = this.querySelector('button[type="submit"]');
            const originalText = submitBtn.textContent;
            submitBtn.disabled = true;
            submitBtn.textContent = 'Traitement...';

            console.log('Envoi de la demande de suppression:', {vm_id: vmId, reason: reason});

            fetch('request_deletion.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({vm_id: parseInt(vmId), reason: reason})
            })
            .then(response => {
                console.log('Réponse reçue:', response);
                console.log('Content-Type:', response.headers.get('Content-Type'));
                
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                }
                
                // Vérifier si c'est vraiment du JSON
                const contentType = response.headers.get('Content-Type');
                if (!contentType || !contentType.includes('application/json')) {
                    throw new Error('Réponse non-JSON reçue du serveur');
                }
                
                return response.json();
            })
            .then(data => {
                console.log('Données JSON reçues:', data);
                
                if (data.success) {
                    alert('Demande de suppression envoyée avec succès');
                    // Fermer le modal
                    const modal = bootstrap.Modal.getInstance(document.getElementById('deletionModal'));
                    modal.hide();
                    // Recharger la page
                    location.reload();
                } else {
                    alert('Erreur: ' + (data.message || 'Erreur inconnue'));
                }
            })
            .catch(error => {
                console.error('Erreur complète:', error);
                alert('Une erreur est survenue: ' + error.message);
            })
            .finally(() => {
                // Réactiver le bouton
                submitBtn.disabled = false;
                submitBtn.textContent = originalText;
            });
        });
    </script>
</body>
</html>
