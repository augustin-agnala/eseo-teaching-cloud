<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('admin');

$request_id = (int)$_GET['id'];

// Récupérer les détails de la demande
$sql = "SELECT r.*, 
               u.username, u.first_name, u.last_name, u.role as user_role,
               c.name as course_name, c.code as course_code, 
               vt.name as vm_type_name,
               admin.first_name as admin_first_name, admin.last_name as admin_last_name
        FROM requests r
        JOIN users u ON r.requester_id = u.id
        LEFT JOIN courses c ON r.course_id = c.id
        LEFT JOIN vm_types vt ON r.vm_type_id = vt.id
        LEFT JOIN users admin ON r.processed_by = admin.id
        WHERE r.id = ?";

$request = null;
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $request_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $request = $result->fetch_assoc();
    $stmt->close();
}

if (!$request) {
    redirect('requests.php');
}

// Récupérer les services de la demande
$services = [];
$sql = "SELECT s.name, s.description, s.category FROM request_services rs 
        JOIN services s ON rs.service_id = s.id 
        WHERE rs.request_id = ?";

if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $request_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($service = $result->fetch_assoc()) {
        $services[] = $service;
    }
    $stmt->close();
}

// Récupérer les VM si déployées
$vms = [];
if (in_array($request['status'], ['deployed', 'provisioning'])) {
    $vms = get_vm_instances_by_request($request_id, $mysqli);
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demande #<?php echo $request['id']; ?> - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-danger">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-shield-alt"></i> Admin Panel</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="requests.php"><i class="fas fa-arrow-left"></i> Retour</a>
                <a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt"></i> Déconnexion</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="row">
            <div class="col-12">
                <h2>
                    <i class="fas fa-file-alt"></i> Demande #<?php echo $request['id']; ?>
                    <span class="badge bg-<?php echo get_status_badge_class($request['status']); ?>">
                        <i class="<?php echo get_status_icon($request['status']); ?>"></i>
                        <?php echo ucfirst($request['status']); ?>
                    </span>
                </h2>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="requests.php">Demandes</a></li>
                        <li class="breadcrumb-item active">Demande #<?php echo $request['id']; ?></li>
                    </ol>
                </nav>
            </div>
        </div>

        <!-- Informations générales -->
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-user"></i> Demandeur</h5>
                    </div>
                    <div class="card-body">
                        <table class="table table-borderless">
                            <tr>
                                <td><strong>Nom:</strong></td>
                                <td><?php echo htmlspecialchars($request['first_name'] . ' ' . $request['last_name']); ?></td>
                            </tr>
                            <tr>
                                <td><strong>Username:</strong></td>
                                <td><?php echo htmlspecialchars($request['username']); ?></td>
                            </tr>
                            <tr>
                                <td><strong>Rôle:</strong></td>
                                <td>
                                    <span class="badge bg-<?php echo $request['user_role'] == 'professor' ? 'primary' : 'success'; ?>">
                                        <?php echo ucfirst($request['user_role']); ?>
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <td><strong>Objectif:</strong></td>
                                <td>
                                    <span class="badge bg-<?php echo $request['purpose'] == 'course' ? 'primary' : 'secondary'; ?>">
                                        <?php echo ucfirst($request['purpose']); ?>
                                    </span>
                                </td>
                            </tr>
                            <?php if ($request['course_name']): ?>
                            <tr>
                                <td><strong>Cours:</strong></td>
                                <td>
                                    <?php echo htmlspecialchars($request['course_name']); ?>
                                    (<?php echo htmlspecialchars($request['course_code']); ?>)
                                </td>
                            </tr>
                            <?php endif; ?>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-cogs"></i> Configuration</h5>
                    </div>
                    <div class="card-body">
                        <p><strong>Quantité:</strong> <?php echo $request['quantity']; ?> VM</p>
                        
                        <?php if ($request['vm_type_name']): ?>
                            <p><strong>Type prédéfini:</strong> <?php echo htmlspecialchars($request['vm_type_name']); ?></p>
                        <?php else: ?>
                            <p><strong>Configuration personnalisée:</strong></p>
                            <ul>
                                <li><strong>CPU:</strong> <?php echo $request['custom_cpu']; ?></li>
                                <li><strong>RAM:</strong> <?php echo $request['custom_ram']; ?> MB</li>
                                <li><strong>Disque:</strong> <?php echo $request['custom_disk']; ?> GB</li>
                                <?php if ($request['custom_os']): ?>
                                    <li><strong>OS:</strong> <?php echo htmlspecialchars($request['custom_os']); ?></li>
                                <?php endif; ?>
                                <?php if ($request['vagrant_box']): ?>
                                    <li><strong>Vagrant Box:</strong> <?php echo htmlspecialchars($request['vagrant_box']); ?></li>
                                <?php endif; ?>
                            </ul>
                        <?php endif; ?>

                        <?php if (!empty($services)): ?>
                            <p><strong>Services supplémentaires:</strong></p>
                            <?php foreach ($services as $service): ?>
                                <span class="badge bg-secondary me-1"><?php echo htmlspecialchars($service['name']); ?></span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Statut et traitement -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-clipboard-check"></i> Statut et traitement</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <p><strong>Créée le:</strong> <?php echo date('d/m/Y H:i', strtotime($request['created_at'])); ?></p>
                                <?php if ($request['approved_at']): ?>
                                    <p><strong>Approuvée le:</strong> <?php echo date('d/m/Y H:i', strtotime($request['approved_at'])); ?></p>
                                <?php endif; ?>
                                <?php if ($request['admin_first_name']): ?>
                                    <p><strong>Traitée par:</strong> <?php echo htmlspecialchars($request['admin_first_name'] . ' ' . $request['admin_last_name']); ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-6">
                                <?php if ($request['notes']): ?>
                                    <p><strong>Notes du demandeur:</strong></p>
                                    <p class="text-muted"><?php echo nl2br(htmlspecialchars($request['notes'])); ?></p>
                                <?php endif; ?>
                                
                                <?php if ($request['admin_comment']): ?>
                                    <p><strong>Commentaire admin:</strong></p>
                                    <div class="alert alert-<?php echo $request['status'] == 'rejected' ? 'danger' : 'info'; ?>">
                                        <?php echo nl2br(htmlspecialchars($request['admin_comment'])); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- VM créées -->
        <?php if (!empty($vms)): ?>
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5><i class="fas fa-server"></i> Machines virtuelles</h5>
                        <?php if ($request['status'] == 'provisioning'): ?>
                            <button class="btn btn-warning" onclick="refreshVMStatus(<?php echo $request['id']; ?>)">
                                <i class="fas fa-sync"></i> Actualiser le statut
                            </button>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <?php foreach ($vms as $vm): ?>
                                <div class="col-md-4 mb-3">
                                    <div class="card vm-card" id="vm-<?php echo $vm['id']; ?>">
                                        <div class="card-body">
                                            <h6 class="card-title">
                                                <i class="fas fa-server"></i> <?php echo htmlspecialchars($vm['name']); ?>
                                            </h6>
                                            <p class="card-text">
                                                <strong>IP:</strong> 
                                                <?php if ($vm['ip_address']): ?>
                                                    <code><?php echo htmlspecialchars($vm['ip_address']); ?></code>
                                                <?php else: ?>
                                                    <span class="text-muted">En cours d'attribution</span>
                                                <?php endif; ?>
                                                <br>
                                                <strong>Statut:</strong> 
                                                <span class="badge bg-<?php echo get_status_badge_class($vm['status']); ?> status-badge">
                                                    <i class="<?php echo get_status_icon($vm['status']); ?>"></i>
                                                    <?php echo ucfirst($vm['status']); ?>
                                                </span>
                                            </p>
                                            
                                            <?php if ($vm['error_message']): ?>
                                                <div class="alert alert-danger alert-sm">
                                                    <small><strong>Erreur:</strong> <?php echo htmlspecialchars($vm['error_message']); ?></small>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <div class="download-buttons" style="<?php echo ($vm['status'] == 'active' && $vm['ssh_private_key_path']) ? '' : 'display:none;'; ?>">
                                                <div class="btn-group w-100" role="group">
                                                    <a href="../download_ssh_key.php?vm_id=<?php echo $vm['id']; ?>&type=private" 
                                                    class="btn btn-sm btn-success">
                                                        <i class="fas fa-download"></i> Clé privée
                                                    </a>
                                                    <a href="../download_ssh_key.php?vm_id=<?php echo $vm['id']; ?>&type=public" 
                                                    class="btn btn-sm btn-info">
                                                        <i class="fas fa-download"></i> Clé publique
                                                    </a>
                                                </div>
                                            </div>
                                            
                                            <?php if ($vm['status'] == 'creating' || $vm['status'] == 'provisioning'): ?>
                                                <div class="alert alert-info alert-sm">
                                                    <i class="fas fa-clock"></i> VM en cours de création...
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Actions -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <a href="requests.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i> Retour aux demandes
                        </a>
                        <?php if ($request['json_file_path'] && file_exists($request['json_file_path'])): ?>
                            <a href="view_json.php?request_id=<?php echo $request['id']; ?>" 
                               class="btn btn-info" target="_blank">
                                <i class="fas fa-file-code"></i> Voir la configuration JSON
                            </a>
                        <?php endif; ?>
                        <?php if ($request['status'] == 'provisioning'): ?>
                            <button class="btn btn-warning" onclick="updateVMStatus(<?php echo $request['id']; ?>)">
                                <i class="fas fa-sync"></i> Vérifier le statut des VM
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function updateVMStatus(requestId) {
            // Simuler la vérification du statut
            fetch('update_vm_status.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({request_id: requestId})
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('Erreur lors de la vérification du statut');
                }
            });
        }
    </script>
    <script>
        function refreshVMStatus(requestId) {
            const button = event.target;
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Actualisation...';
            
            // Polling simple pour vérifier les mises à jour
            fetch(`../api/get_vm_status.php?request_id=${requestId}`)
                .then(response => response.json())
                .then(data => {
                    let hasChanges = false;
                    
                    data.vms.forEach(vm => {
                        const vmElement = document.getElementById(`vm-${vm.id}`);
                        if (vmElement) {
                            // Mettre à jour le statut
                            const statusBadge = vmElement.querySelector('.status-badge');
                            const currentStatus = statusBadge.textContent.trim().toLowerCase();
                            
                            if (currentStatus !== vm.status.toLowerCase()) {
                                statusBadge.className = `badge bg-${getStatusClass(vm.status)} status-badge`;
                                statusBadge.innerHTML = `<i class="${getStatusIcon(vm.status)}"></i> ${vm.status}`;
                                hasChanges = true;
                            }
                            
                            // Mettre à jour l'IP si disponible
                            if (vm.ip_address) {
                                const ipElement = vmElement.querySelector('code');
                                if (ipElement && ipElement.textContent !== vm.ip_address) {
                                    ipElement.textContent = vm.ip_address;
                                    hasChanges = true;
                                }
                            }
                            
                            // Afficher/masquer les boutons de téléchargement
                            const downloadButtons = vmElement.querySelector('.download-buttons');
                            if (vm.status === 'active' && vm.ssh_keys_ready) {
                                downloadButtons.style.display = 'block';
                                hasChanges = true;
                            } else {
                                downloadButtons.style.display = 'none';
                            }
                        }
                    });
                    
                    if (data.all_deployed) {
                        location.reload(); // Recharger pour voir le nouveau statut de la demande
                    } else if (hasChanges) {
                        button.innerHTML = '<i class="fas fa-check"></i> Mis à jour';
                        setTimeout(() => {
                            button.disabled = false;
                            button.innerHTML = '<i class="fas fa-sync"></i> Actualiser le statut';
                        }, 2000);
                    } else {
                        button.disabled = false;
                        button.innerHTML = '<i class="fas fa-sync"></i> Actualiser le statut';
                    }
                })
                .catch(error => {
                    console.error('Erreur:', error);
                    button.disabled = false;
                    button.innerHTML = '<i class="fas fa-sync"></i> Actualiser le statut';
                });
        }

        function getStatusClass(status) {
            const statusClasses = {
                'creating': 'info',
                'active': 'success',
                'error': 'danger',
                'stopped': 'warning',
                'provisioning': 'info'
            };
            return statusClasses[status] || 'secondary';
        }

        function getStatusIcon(status) {
            const statusIcons = {
                'creating': 'fas fa-spinner fa-spin',
                'active': 'fas fa-check',
                'error': 'fas fa-exclamation-triangle',
                'stopped': 'fas fa-stop',
                'provisioning': 'fas fa-cogs'
            };
            return statusIcons[status] || 'fas fa-question';
        }
    </script>
</body>
</html>
