<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('professor');

$request_id = (int)$_GET['id'];

// Récupérer les détails de la demande
$sql = "SELECT r.*, c.name as course_name, c.code as course_code, vt.name as vm_type_name,
               admin.first_name as admin_first_name, admin.last_name as admin_last_name
        FROM requests r
        LEFT JOIN courses c ON r.course_id = c.id
        LEFT JOIN vm_types vt ON r.vm_type_id = vt.id
        LEFT JOIN users admin ON r.processed_by = admin.id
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
    redirect('my_requests.php');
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
if ($request['status'] == 'deployed') {
    $vms = get_vm_instances_by_request($request_id, $mysqli);
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demande #<?php echo $request['id']; ?> - Professeur</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-chalkboard-teacher"></i> Professeur Panel</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="my_requests.php"><i class="fas fa-arrow-left"></i> Retour</a>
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
                        <li class="breadcrumb-item"><a href="my_requests.php">Mes demandes</a></li>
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
                        <h5><i class="fas fa-info-circle"></i> Informations générales</h5>
                    </div>
                    <div class="card-body">
                        <table class="table table-borderless">
                            <tr>
                                <td><strong>ID:</strong></td>
                                <td>#<?php echo $request['id']; ?></td>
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
                            <tr>
                                <td><strong>Quantité:</strong></td>
                                <td><?php echo $request['quantity']; ?> VM</td>
                            </tr>
                            <tr>
                                <td><strong>Créée le:</strong></td>
                                <td><?php echo date('d/m/Y H:i', strtotime($request['created_at'])); ?></td>
                            </tr>
                            <?php if ($request['approved_at']): ?>
                            <tr>
                                <td><strong>Approuvée le:</strong></td>
                                <td><?php echo date('d/m/Y H:i', strtotime($request['approved_at'])); ?></td>
                            </tr>
                            <?php endif; ?>
                            <?php if ($request['admin_first_name']): ?>
                            <tr>
                                <td><strong>Traitée par:</strong></td>
                                <td><?php echo htmlspecialchars($request['admin_first_name'] . ' ' . $request['admin_last_name']); ?></td>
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
                            <div class="row">
                                <?php foreach ($services as $service): ?>
                                    <div class="col-12 mb-1">
                                        <span class="badge bg-secondary">
                                            <i class="fas fa-puzzle-piece"></i> <?php echo htmlspecialchars($service['name']); ?>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Notes et commentaires -->
        <?php if ($request['notes'] || $request['admin_comment']): ?>
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-comment"></i> Notes et commentaires</h5>
                    </div>
                    <div class="card-body">
                        <?php if ($request['notes']): ?>
                            <div class="mb-3">
                                <h6>Vos notes:</h6>
                                <p><?php echo nl2br(htmlspecialchars($request['notes'])); ?></p>
                            </div>
                        <?php endif; ?>

                        <?php if ($request['admin_comment']): ?>
                            <div class="alert alert-<?php echo $request['status'] == 'rejected' ? 'danger' : 'info'; ?>">
                                <h6>Commentaire de l'administrateur:</h6>
                                <p class="mb-0"><?php echo nl2br(htmlspecialchars($request['admin_comment'])); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- VM déployées -->
        <?php if ($request['status'] == 'deployed' && !empty($vms)): ?>
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5><i class="fas fa-server"></i> Machines virtuelles déployées</h5>
                        <a href="view_vms.php?request_id=<?php echo $request['id']; ?>" class="btn btn-primary">
                            <i class="fas fa-cogs"></i> Gérer les VM
                        </a>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <?php foreach ($vms as $vm): ?>
                                <div class="col-md-4 mb-3">
                                    <div class="card vm-card <?php echo $vm['student_id'] ? 'assigned' : 'unassigned'; ?>">
                                        <div class="card-body">
                                            <h6 class="card-title">
                                                <i class="fas fa-server"></i> <?php echo htmlspecialchars($vm['name']); ?>
                                            </h6>
                                            <p class="card-text">
                                                <strong>IP:</strong> <code><?php echo htmlspecialchars($vm['ip_address']); ?></code><br>
                                                <strong>Statut:</strong> 
                                                <span class="badge bg-<?php echo get_status_badge_class($vm['status']); ?>">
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
                        <a href="my_requests.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i> Retour aux demandes
                        </a>
                        <?php if ($request['status'] == 'deployed'): ?>
                            <a href="view_vms.php?request_id=<?php echo $request['id']; ?>" class="btn btn-primary">
                                <i class="fas fa-server"></i> Gérer les VM
                            </a>
                        <?php endif; ?>
                        <?php if ($request['json_file_path'] && file_exists($request['json_file_path'])): ?>
                            <a href="../admin/view_json.php?request_id=<?php echo $request['id']; ?>" 
                               class="btn btn-info" target="_blank">
                                <i class="fas fa-file-code"></i> Voir la configuration JSON
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
