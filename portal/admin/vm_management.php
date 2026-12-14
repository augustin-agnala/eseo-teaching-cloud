<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('admin');

$message = '';

// Traitement des actions
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] == 'terminate') {
        $vm_id = (int)$_POST['vm_id'];
        
        // Mettre � jour le statut dans la base de donn�es
        $sql = "UPDATE vm_instances SET status = 'terminated', terminated_at = NOW() WHERE id = ?";
        if ($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param("i", $vm_id);
            if ($stmt->execute()) {
                // Supprimer les assignations
                $sql2 = "DELETE FROM assignments WHERE vm_instance_id = ?";
                if ($stmt2 = $mysqli->prepare($sql2)) {
                    $stmt2->bind_param("i", $vm_id);
                    $stmt2->execute();
                    $stmt2->close();
                }
                
                // Utiliser la fonction de nettoyage des fichiers
                if (cleanup_vm_files($vm_id)) {
                    $message = '<div class="alert alert-success">VM termin�e avec succ�s! Les fichiers de cl�s ont �t� supprim�s.</div>';
                } else {
                    $message = '<div class="alert alert-warning">VM termin�e, mais erreur lors de la suppression des fichiers de cl�s.</div>';
                }
            } else {
                $message = '<div class="alert alert-danger">Erreur lors de la terminaison de la VM.</div>';
            }
            $stmt->close();
        }
    }
}

// R�cup�rer toutes les VM avec leurs informations
$filter_status = $_GET['status'] ?? '';
$filter_requester = $_GET['requester'] ?? '';

$sql = "SELECT vi.*, r.purpose, r.quantity,
               u.username, u.first_name, u.last_name, u.role as requester_role,
               vt.name as vm_type_name, c.name as course_name, c.code as course_code,
               student.first_name as student_first_name, student.last_name as student_last_name,
               student.username as student_username
        FROM vm_instances vi
        JOIN requests r ON vi.request_id = r.id
        JOIN users u ON r.requester_id = u.id
        LEFT JOIN vm_types vt ON r.vm_type_id = vt.id
        LEFT JOIN courses c ON r.course_id = c.id
        LEFT JOIN assignments a ON vi.id = a.vm_instance_id
        LEFT JOIN users student ON a.student_id = student.id
        WHERE 1=1";

$params = [];
$types = "";

if ($filter_status) {
    $sql .= " AND vi.status = ?";
    $params[] = $filter_status;
    $types .= "s";
}

if ($filter_requester) {
    $sql .= " AND u.role = ?";
    $params[] = $filter_requester;
    $types .= "s";
}

$sql .= " ORDER BY vi.created_at DESC";

$vms = [];
if ($stmt = $mysqli->prepare($sql)) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($vm = $result->fetch_assoc()) {
        $vms[] = $vm;
    }
    $stmt->close();
}

// Statistiques
$stats = [
    'total_vms' => 0,
    'active_vms' => 0,
    'terminated_vms' => 0,
    'assigned_vms' => 0
];

// Test simple d'abord
$sql = "SELECT COUNT(*) as total FROM vm_instances";
$result = $mysqli->query($sql);
if ($result && $row = $result->fetch_assoc()) {
    $stats['total_vms'] = $row['total'];
}

$sql = "SELECT COUNT(*) as active_count FROM vm_instances WHERE status = 'active'";
$result = $mysqli->query($sql);
if ($result && $row = $result->fetch_assoc()) {
    $stats['active_vms'] = $row['active_count'];
}

$sql = "SELECT COUNT(*) as terminated_count FROM vm_instances WHERE status = 'terminated'";
$result = $mysqli->query($sql);
if ($result && $row = $result->fetch_assoc()) {
    $stats['terminated_vms'] = $row['terminated_count'];
}

$sql = "SELECT COUNT(DISTINCT vm_instance_id) as assigned FROM assignments a JOIN vm_instances vi ON a.vm_instance_id = vi.id WHERE vi.status = 'active'";
$result = $mysqli->query($sql);
if ($result && $row = $result->fetch_assoc()) {
    $stats['assigned_vms'] = $row['assigned'];
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des VM - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-danger">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-shield-alt"></i> Admin Panel</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt"></i> D�connexion</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <h2><i class="fas fa-server"></i> Gestion des Machines Virtuelles</h2>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active">VM Management</li>
                    </ol>
                </nav>
            </div>
        </div>

        <?php echo $message; ?>

        <!-- Statistiques -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card stats-card bg-primary text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['total_vms']; ?></h3>
                        <p class="mb-0"><i class="fas fa-server"></i> VM Totales</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stats-card bg-success text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['active_vms']; ?></h3>
                        <p class="mb-0"><i class="fas fa-play"></i> VM Actives</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stats-card bg-info text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['assigned_vms']; ?></h3>
                        <p class="mb-0"><i class="fas fa-user-check"></i> VM Assign�es</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stats-card bg-secondary text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['terminated_vms']; ?></h3>
                        <p class="mb-0"><i class="fas fa-stop"></i> VM Termin�es</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filtres -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Filtrer par statut:</label>
                                <select name="status" class="form-select">
                                    <option value="">Tous les statuts</option>
                                    <option value="creating" <?php echo $filter_status == 'creating' ? 'selected' : ''; ?>>En cr�ation</option>
                                    <option value="active" <?php echo $filter_status == 'active' ? 'selected' : ''; ?>>Actives</option>
                                    <option value="stopped" <?php echo $filter_status == 'stopped' ? 'selected' : ''; ?>>Arr�t�es</option>
                                    <option value="terminated" <?php echo $filter_status == 'terminated' ? 'selected' : ''; ?>>Termin�es</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Filtrer par demandeur:</label>
                                <select name="requester" class="form-select">
                                    <option value="">Tous les demandeurs</option>
                                    <option value="professor" <?php echo $filter_requester == 'professor' ? 'selected' : ''; ?>>Professeurs</option>
                                    <option value="student" <?php echo $filter_requester == 'student' ? 'selected' : ''; ?>>�tudiants</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">&nbsp;</label>
                                <div>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-filter"></i> Filtrer
                                    </button>
                                    <a href="vm_management.php" class="btn btn-secondary">
                                        <i class="fas fa-times"></i> Reset
                                    </a>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Liste des VM -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-list"></i> Liste des machines virtuelles (<?php echo count($vms); ?>)</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($vms)): ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i> Aucune machine virtuelle trouv�e avec les filtres s�lectionn�s.
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Nom</th>
                                            <th>Demandeur</th>
                                            <th>Type/Cours</th>
                                            <th>IP</th>
                                            <th>Assign�e �</th>
                                            <th>Statut</th>
                                            <th>Cr��e le</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($vms as $vm): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($vm['name']); ?></strong>
                                                <br><small class="text-muted">ID: <?php echo $vm['id']; ?></small>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php echo $vm['requester_role'] == 'professor' ? 'primary' : 'success'; ?>">
                                                    <?php echo ucfirst($vm['requester_role']); ?>
                                                </span><br>
                                                <strong><?php echo htmlspecialchars($vm['first_name'] . ' ' . $vm['last_name']); ?></strong><br>
                                                <small class="text-muted">@<?php echo htmlspecialchars($vm['username']); ?></small>
                                            </td>
                                            <td>
                                                <strong><?php echo ucfirst($vm['purpose']); ?></strong><br>
                                                <?php if ($vm['course_name']): ?>
                                                    <small class="text-info">
                                                        <i class="fas fa-book"></i> 
                                                        <?php echo htmlspecialchars($vm['course_name']); ?>
                                                        (<?php echo htmlspecialchars($vm['course_code']); ?>)
                                                    </small>
                                                <?php else: ?>
                                                    <small class="text-muted">
                                                        <?php echo htmlspecialchars($vm['vm_type_name'] ?: 'Personnalis�'); ?>
                                                    </small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <code><?php echo htmlspecialchars($vm['ip_address']); ?></code>
                                                <?php if ($vm['zabbix_hostid']): ?>
                                                    <br><small class="text-success">
                                                        <i class="fas fa-chart-line"></i> Monitoring actif
                                                    </small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($vm['student_first_name']): ?>
                                                    <span class="badge bg-success">Assign�e</span><br>
                                                    <strong><?php echo htmlspecialchars($vm['student_first_name'] . ' ' . $vm['student_last_name']); ?></strong><br>
                                                    <small class="text-muted">@<?php echo htmlspecialchars($vm['student_username']); ?></small>
                                                <?php else: ?>
                                                    <span class="badge bg-warning">Non assign�e</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php echo get_status_badge_class($vm['status']); ?>">
                                                    <i class="<?php echo get_status_icon($vm['status']); ?>"></i>
                                                    <?php echo ucfirst($vm['status']); ?>
                                                </span>
                                                <?php if ($vm['terminated_at']): ?>
                                                    <br><small class="text-muted">
                                                        Termin�e: <?php echo date('d/m/Y', strtotime($vm['terminated_at'])); ?>
                                                    </small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php echo date('d/m/Y H:i', strtotime($vm['created_at'])); ?><br>
                                                <small class="text-muted"><?php echo time_ago($vm['created_at']); ?></small>
                                            </td>
                                            <td>
                                                <div class="btn-group-vertical" role="group">
                                                    <button class="btn btn-sm btn-outline-primary" 
                                                            onclick="viewVM(<?php echo $vm['id']; ?>)">
                                                        <i class="fas fa-eye"></i> Voir
                                                    </button>
                                                    <a href="../download_ssh_key.php?vm_id=<?php echo $vm['id']; ?>&type=private" 
                                                       class="btn btn-sm btn-outline-success">
                                                        <i class="fas fa-download"></i> Cl� priv�e
                                                    </a>
                                                    <a href="../download_ssh_key.php?vm_id=<?php echo $vm['id']; ?>&type=public" 
                                                       class="btn btn-sm btn-outline-info">
                                                        <i class="fas fa-download"></i> Cl� publique
                                                    </a>
                                                    <?php if ($vm['zabbix_graph_url']): ?>
                                                        <a href="<?php echo htmlspecialchars($vm['zabbix_graph_url']); ?>" 
                                                           class="btn btn-sm btn-outline-warning" target="_blank">
                                                            <i class="fas fa-chart-line"></i> Monitoring
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal de terminaison de VM -->
    <div class="modal fade" id="terminateVMModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title text-danger"><i class="fas fa-stop"></i> Terminer la VM</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="terminate">
                        <input type="hidden" name="vm_id" id="terminate_vm_id">
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            �tes-vous s�r de vouloir terminer la VM <strong id="terminate_vm_name"></strong> ?
                            <br><br>
                            <strong>Cette action :</strong>
                            <ul class="mb-0">
                                <li>Arr�tera d�finitivement la machine virtuelle</li>
                                <li>Supprimera toutes les assignations</li>
                                <li>Supprimera les fichiers de cl�s SSH</li>
                                <li>Ne peut pas �tre annul�e</li>
                            </ul>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="fas fa-stop"></i> Terminer d�finitivement
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal de d�tails VM -->
    <div class="modal fade" id="viewVMModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-server"></i> D�tails de la VM</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="vm-details-content">
                    <div class="text-center">
                        <div class="spinner-border" role="status">
                            <span class="visually-hidden">Chargement...</span>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function terminateVM(vmId, vmName) {
            document.getElementById('terminate_vm_id').value = vmId;
            document.getElementById('terminate_vm_name').textContent = vmName;
            
            const modal = new bootstrap.Modal(document.getElementById('terminateVMModal'));
            modal.show();
        }
        
        function viewVM(vmId) {
            // R�initialiser le contenu du modal
            document.getElementById('vm-details-content').innerHTML = `
                <div class="text-center">
                    <div class="spinner-border" role="status">
                        <span class="visually-hidden">Chargement...</span>
                    </div>
                </div>
            `;
            
            // Afficher le modal
            const modal = new bootstrap.Modal(document.getElementById('viewVMModal'));
            modal.show();
            
            // Charger les d�tails de la VM via AJAX
            fetch(`get_vm_details.php?id=${vmId}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Erreur r�seau');
                    }
                    return response.text();
                })
                .then(data => {
                    document.getElementById('vm-details-content').innerHTML = data;
                })
                .catch(error => {
                    console.error('Erreur:', error);
                    document.getElementById('vm-details-content').innerHTML = `
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-triangle"></i>
                            Erreur lors du chargement des d�tails de la VM
                        </div>
                    `;
                });
        }
        
        // Actualiser la page toutes les 30 secondes pour voir les changements de statut
        setInterval(function() {
            // V�rifier s'il n'y a pas de modal ouvert avant de recharger
            if (!document.querySelector('.modal.show')) {
                location.reload();
            }
        }, 30000);
    </script>
</body>
</html>
