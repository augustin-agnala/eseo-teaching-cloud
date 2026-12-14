<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('student');

// Récupérer les VM assignées à l'étudiant + ses VM personnelles
$vms = [];
$sql = "SELECT vi.*, 
               r.purpose, 
               r.is_group_vm, 
               r.group_name,
               r.ssh_access_blocked,
               a.assigned_at,
               c.name as course_name,
               c.code as course_code
        FROM vm_instances vi
        LEFT JOIN assignments a ON vi.id = a.vm_instance_id
        LEFT JOIN requests r ON vi.request_id = r.id
        LEFT JOIN courses c ON r.course_id = c.id
        WHERE (a.student_id = ? OR r.requester_id = ?) 
        AND vi.status IN ('active', 'creating', 'provisioning')
        ORDER BY vi.created_at DESC";

if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("ii", $_SESSION['user_id'], $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $vms[] = $row;
    }
    $stmt->close();
}

// Vérifier si des VM ont été supprimées récemment
$sql = "SELECT name FROM vm_instances WHERE status = 'terminated' AND id IN (
    SELECT vi.id FROM assignments a JOIN vm_instances vi ON a.vm_instance_id = vi.id WHERE a.student_id = ?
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

?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes VM - Étudiant</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-success">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-user-graduate"></i> Étudiant</a>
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

        <div class="row mb-3">
            <div class="col-12">
                <a href="request.php" class="btn btn-success">
                    <i class="fas fa-plus"></i> Nouvelle demande personnelle
                </a>
            </div>
        </div>

        <div class="row">
            <div class="col-12">
                <?php if (empty($vms)): ?>
                    <div class="alert alert-info text-center">
                        <i class="fas fa-info-circle fa-3x mb-3"></i>
                        <h4>Aucune VM trouvée</h4>
                        <p>Vous n'avez aucune machine virtuelle assignée ou personnelle.</p>
                    </div>
                <?php else: ?>
                    <div class="row">
                        <?php foreach ($vms as $vm): ?>
                        <div class="col-md-6 col-lg-4 mb-4">
                            <div class="card vm-card">
                                <div class="card-header">
                                    <h6 class="mb-0">
                                        <i class="fas fa-server"></i> <?php echo htmlspecialchars($vm['name']); ?>
                                        <?php if ($vm['is_group_vm']): ?>
                                            <span class="badge bg-info">Groupe</span>
                                        <?php endif; ?>
                                    </h6>
                                </div>
                                <div class="card-body">
                                    <p class="card-text">
                                        <strong>IP:</strong> <code><?php echo htmlspecialchars($vm['ip_address']); ?></code><br>
                                        <strong>Statut:</strong> 
                                        <span class="badge bg-<?php echo get_status_badge_class($vm['status']); ?>">
                                            <?php echo ucfirst($vm['status']); ?>
                                        </span><br>
                                        <?php if ($vm['course_name']): ?>
                                            <strong>Cours:</strong> <?php echo htmlspecialchars($vm['course_name']); ?>
                                        <?php else: ?>
                                            <strong>Type:</strong> Personnelle
                                        <?php endif; ?>
                                    </p>
                                    
                                    <div class="btn-group w-100 mb-2" role="group">
                                        <a href="vm_details.php?id=<?php echo $vm['id']; ?>" 
                                           class="btn btn-sm btn-primary">
                                            <i class="fas fa-eye"></i> Détails
                                        </a>
                                        <?php if (!$vm['ssh_access_blocked'] && $vm['status'] == 'active'): ?>
                                            <a href="../download_ssh_key.php?vm_id=<?php echo $vm['id']; ?>&type=private" 
                                               class="btn btn-sm btn-success">
                                                <i class="fas fa-download"></i> SSH
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php if ($vm['purpose'] == 'personal'): ?>
                                        <button class="btn btn-sm btn-danger w-100" 
                                                onclick="requestDeletion(<?php echo $vm['id']; ?>)">
                                            <i class="fas fa-trash"></i> Demander suppression
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Modal de demande de suppression -->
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
            
            fetch('request_deletion.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({vm_id: vmId, reason: reason})
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('Erreur: ' + data.message);
                }
            });
        });
    </script>
</body>
</html>
