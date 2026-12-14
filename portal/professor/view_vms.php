<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('professor');

$request_id = (int)$_GET['request_id'];

// Vérifier que la demande appartient au professeur
$sql = "SELECT r.*, c.name as course_name, c.code as course_code, vt.name as vm_type_name
        FROM requests r
        LEFT JOIN courses c ON r.course_id = c.id
        LEFT JOIN vm_types vt ON r.vm_type_id = vt.id
        WHERE r.id = ? AND r.requester_id = ?";

$request = null;
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("ii", $request_id, $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $request = $result->fetch_assoc();
    $stmt->close();
}

if (!$request) {
    redirect('my_vms.php');
}

// Récupérer les VM de cette demande
$vms = get_vm_instances_by_request($request_id, $mysqli);

// Récupérer la liste des étudiants pour assignation
$students = [];
if ($request['purpose'] == 'course' && $request['course_id']) {
    $sql = "SELECT u.id, u.username, u.first_name, u.last_name, u.email
            FROM users u
            WHERE u.role = 'student'
            ORDER BY u.last_name, u.first_name";
    
    if ($result = $mysqli->query($sql)) {
        while ($student = $result->fetch_assoc()) {
            $students[] = $student;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VM - <?php echo htmlspecialchars($request['course_name'] ?: 'Personnel'); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-chalkboard-teacher"></i> Professeur Panel</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="my_vms.php"><i class="fas fa-arrow-left"></i> Retour</a>
                <a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt"></i> Déconnexion</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <h2>
                    <i class="fas fa-server"></i> 
                    <?php if ($request['purpose'] == 'course'): ?>
                        VM du cours: <?php echo htmlspecialchars($request['course_name']); ?>
                    <?php else: ?>
                        Mes VM personnelles
                    <?php endif; ?>
                </h2>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="my_vms.php">Mes VM</a></li>
                        <li class="breadcrumb-item active">
                            <?php echo htmlspecialchars($request['course_name'] ?: 'Personnel'); ?>
                        </li>
                    </ol>
                </nav>
            </div>
        </div>

        <!-- Informations de la demande -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-info-circle"></i> Informations de la demande</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <p><strong>ID Demande:</strong> #<?php echo $request['id']; ?></p>
                                <p><strong>Type:</strong> <?php echo htmlspecialchars($request['vm_type_name'] ?: 'Configuration personnalisée'); ?></p>
                                <p><strong>Quantité demandée:</strong> <?php echo $request['quantity']; ?></p>
                            </div>
                            <div class="col-md-6">
                                <p><strong>Statut:</strong> 
                                    <span class="badge bg-<?php echo get_status_badge_class($request['status']); ?>">
                                        <i class="<?php echo get_status_icon($request['status']); ?>"></i>
                                        <?php echo ucfirst($request['status']); ?>
                                    </span>
                                </p>
                                <p><strong>Date de création:</strong> <?php echo date('d/m/Y H:i', strtotime($request['created_at'])); ?></p>
                                <p><strong>VM déployées:</strong> <?php echo count($vms); ?>/<?php echo $request['quantity']; ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Liste des VM -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5><i class="fas fa-list"></i> Machines Virtuelles</h5>
                        <?php if ($request['purpose'] == 'course'): ?>
                            <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#assignModal">
                                <i class="fas fa-user-plus"></i> Assigner en masse
                            </button>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <?php if (empty($vms)): ?>
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle"></i> 
                                Aucune VM déployée pour cette demande.
                            </div>
                        <?php else: ?>
                            <div class="row">
                                <?php foreach ($vms as $vm): ?>
                                    <div class="col-md-6 mb-3">
                                        <div class="card vm-card <?php echo $vm['student_id'] ? 'assigned' : 'unassigned'; ?>">
                                            <div class="card-body">
                                                <div class="d-flex justify-content-between align-items-start">
                                                    <div>
                                                        <h6 class="card-title">
                                                            <i class="fas fa-server"></i> <?php echo htmlspecialchars($vm['name']); ?>
                                                        </h6>
                                                        <p class="card-text">
                                                            <strong>IP:</strong> <code><?php echo htmlspecialchars($vm['ip_address']); ?></code><br>
                                                            <strong>Statut:</strong> 
                                                            <span class="badge bg-<?php echo get_status_badge_class($vm['status']); ?>">
                                                                <i class="<?php echo get_status_icon($vm['status']); ?>"></i>
                                                                <?php echo ucfirst($vm['status']); ?>
                                                            </span>
                                                        </p>
                                                        <?php if ($vm['student_id']): ?>
                                                            <p class="text-success">
                                                                <i class="fas fa-user-check"></i> 
                                                                Assignée à: <?php echo htmlspecialchars($vm['first_name'] . ' ' . $vm['last_name']); ?>
                                                            </p>
                                                        <?php else: ?>
                                                            <p class="text-warning">
                                                                <i class="fas fa-user-times"></i> Non assignée
                                                            </p>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="dropdown">
                                                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" 
                                                                type="button" data-bs-toggle="dropdown">
                                                            <i class="fas fa-cog"></i>
                                                        </button>
                                                        <ul class="dropdown-menu">
                                                            <li>
                                                                <a class="dropdown-item" href="#" 
                                                                   onclick="viewVMDetails(<?php echo $vm['id']; ?>)">
                                                                    <i class="fas fa-info-circle"></i> Détails
                                                                </a>
                                                            </li>
                                                            <li>
                                                                <a class="dropdown-item" href="../download_ssh_key.php?vm_id=<?php echo $vm['id']; ?>&type=private">
                                                                    <i class="fas fa-download"></i> Clé privée
                                                                </a>
                                                            </li>
                                                            <li>
                                                                <a class="dropdown-item" href="../download_ssh_key.php?vm_id=<?php echo $vm['id']; ?>&type=public">
                                                                    <i class="fas fa-download"></i> Clé publique
                                                                </a>
                                                            </li>
                                                            <?php if ($vm['zabbix_graph_url']): ?>
                                                                <li>
                                                                    <a class="dropdown-item" href="<?php echo htmlspecialchars($vm['zabbix_graph_url']); ?>" target="_blank">
                                                                        <i class="fas fa-chart-line"></i> Monitoring
                                                                    </a>
                                                                </li>
                                                            <?php endif; ?>
                                                            <?php if ($request['purpose'] == 'course'): ?>
                                                                <li><hr class="dropdown-divider"></li>
                                                                <li>
                                                                    <a class="dropdown-item" href="#" 
                                                                       onclick="assignVM(<?php echo $vm['id']; ?>)">
                                                                        <i class="fas fa-user-plus"></i> 
                                                                        <?php echo $vm['student_id'] ? 'Réassigner' : 'Assigner'; ?>
                                                                    </a>
                                                                </li>
                                                                <?php if ($vm['student_id']): ?>
                                                                    <li>
                                                                        <a class="dropdown-item text-warning" href="#" 
                                                                           onclick="unassignVM(<?php echo $vm['id']; ?>)">
                                                                            <i class="fas fa-user-minus"></i> Désassigner
                                                                        </a>
                                                                    </li>
                                                                <?php endif; ?>
                                                            <?php endif; ?>
                                                        </ul>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal d'assignation -->
    <?php if ($request['purpose'] == 'course'): ?>
    <div class="modal fade" id="assignModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-user-plus"></i> Assigner les VM aux étudiants</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="assignForm">
                        <input type="hidden" name="request_id" value="<?php echo $request_id; ?>">
                        <div class="row">
                            <div class="col-md-6">
                                <h6>VM disponibles</h6>
                                <div id="available-vms">
                                    <?php foreach ($vms as $vm): ?>
                                        <?php if (!$vm['student_id']): ?>
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" 
                                                       name="vm_ids[]" value="<?php echo $vm['id']; ?>">
                                                <label class="form-check-label">
                                                    <?php echo htmlspecialchars($vm['name']); ?> 
                                                    (<?php echo htmlspecialchars($vm['ip_address']); ?>)
                                                </label>
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <h6>Étudiants</h6>
                                <select class="form-select" name="student_id" required>
                                    <option value="">Sélectionner un étudiant</option>
                                    <?php foreach ($students as $student): ?>
                                        <option value="<?php echo $student['id']; ?>">
                                            <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>
                                            (<?php echo htmlspecialchars($student['username']); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="button" class="btn btn-success" onclick="submitAssignment()">
                        <i class="fas fa-save"></i> Assigner
                    </button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function viewVMDetails(vmId) {
            window.open(`vm_details.php?id=${vmId}`, '_blank');
        }

        function assignVM(vmId) {
            // Logique d'assignation individuelle
            window.location.href = `assign_vm.php?vm_id=${vmId}`;
        }

        function unassignVM(vmId) {
            if (confirm('Êtes-vous sûr de vouloir désassigner cette VM ?')) {
                fetch('unassign_vm.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({vm_id: vmId})
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        location.reload();
                    } else {
                        alert('Erreur lors de la désassignation');
                    }
                });
            }
        }

        function submitAssignment() {
            const form = document.getElementById('assignForm');
            const formData = new FormData(form);
            
            fetch('assign_vm_action.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('Erreur lors de l\'assignation: ' + data.message);
                }
            });
        }
    </script>
</body>
</html>
