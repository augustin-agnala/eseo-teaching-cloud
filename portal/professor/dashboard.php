<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('professor');

// Statistiques du professeur
$stats = [
    'total_requests' => 0,
    'pending_requests' => 0,
    'active_vms' => 0,
    'total_courses' => 0,
    'assigned_vms' => 0,
    'unassigned_vms' => 0
];

// Récupérer les statistiques
$sql = "SELECT COUNT(*) as count FROM requests WHERE requester_id = ?";
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['total_requests'] = $result->fetch_assoc()['count'];
    $stmt->close();
}

$sql = "SELECT COUNT(*) as count FROM requests WHERE requester_id = ? AND status = 'pending'";
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['pending_requests'] = $result->fetch_assoc()['count'];
    $stmt->close();
}

$sql = "SELECT COUNT(DISTINCT vi.id) as count 
        FROM vm_instances vi 
        JOIN requests r ON vi.request_id = r.id 
        WHERE r.requester_id = ? AND vi.status = 'active'";
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['active_vms'] = $result->fetch_assoc()['count'];
    $stmt->close();
}

$sql = "SELECT COUNT(*) as count FROM courses WHERE professor_id = ?";
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['total_courses'] = $result->fetch_assoc()['count'];
    $stmt->close();
}

// VM assignées et non assignées
$sql = "SELECT 
            COUNT(DISTINCT vi.id) as total,
            COUNT(DISTINCT a.vm_instance_id) as assigned
        FROM vm_instances vi 
        JOIN requests r ON vi.request_id = r.id 
        LEFT JOIN assignments a ON vi.id = a.vm_instance_id
        WHERE r.requester_id = ? AND vi.status = 'active'";
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stats['assigned_vms'] = $row['assigned'];
    $stats['unassigned_vms'] = $row['total'] - $row['assigned'];
    $stmt->close();
}

// Récupérer les demandes récentes
$recent_requests = get_user_requests($_SESSION['user_id'], $mysqli);
$recent_requests = array_slice($recent_requests, 0, 5);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Professeur - Cloud VM Manager</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container-fluid">
            <a class="navbar-brand" href="#"><i class="fas fa-chalkboard-teacher"></i> Professeur Panel</a>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text me-3">
                    <i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['first_name'] . ' ' . $_SESSION['last_name']); ?>
                </span>
                <a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt"></i> Déconnexion</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <div class="dashboard-card" style="background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);">
                    <h2><i class="fas fa-tachometer-alt"></i> Dashboard Professeur</h2>
                    <p class="mb-0">Bienvenue dans votre espace de gestion des machines virtuelles</p>
                </div>
            </div>
        </div>

        <!-- Statistiques -->
        <div class="row mb-4">
            <div class="col-md-2">
                <div class="card stats-card bg-primary text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['total_requests']; ?></h3>
                        <p class="mb-0"><i class="fas fa-file-alt"></i> Demandes totales</p>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card stats-card bg-warning text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['pending_requests']; ?></h3>
                        <p class="mb-0"><i class="fas fa-clock"></i> En attente</p>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card stats-card bg-success text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['active_vms']; ?></h3>
                        <p class="mb-0"><i class="fas fa-server"></i> VM actives</p>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card stats-card bg-info text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['total_courses']; ?></h3>
                        <p class="mb-0"><i class="fas fa-book"></i> Cours</p>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card stats-card bg-success text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['assigned_vms']; ?></h3>
                        <p class="mb-0"><i class="fas fa-user-check"></i> VM assignées</p>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card stats-card bg-warning text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['unassigned_vms']; ?></h3>
                        <p class="mb-0"><i class="fas fa-user-times"></i> VM libres</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Actions rapides -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-bolt"></i> Actions rapides</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3 mb-3">
                                <a href="request.php" class="btn btn-primary w-100">
                                    <i class="fas fa-plus"></i><br>
                                    Nouvelle demande de VM
                                </a>
                            </div>
                            <div class="col-md-3 mb-3">
                                <a href="my_requests.php" class="btn btn-info w-100">
                                    <i class="fas fa-list"></i><br>
                                    Mes demandes
                                    <?php if ($stats['pending_requests'] > 0): ?>
                                        <span class="badge bg-warning"><?php echo $stats['pending_requests']; ?></span>
                                    <?php endif; ?>
                                </a>
                            </div>
                            <div class="col-md-3 mb-3">
                                <a href="my_vms.php" class="btn btn-success w-100">
                                    <i class="fas fa-server"></i><br>
                                    Mes VM
                                </a>
                            </div>
                            <div class="col-md-3 mb-3">
                                <a href="courses.php" class="btn btn-warning w-100">
                                    <i class="fas fa-book"></i><br>
                                    Mes cours
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Demandes récentes -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5><i class="fas fa-history"></i> Demandes récentes</h5>
                        <a href="my_requests.php" class="btn btn-sm btn-primary">Voir toutes</a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($recent_requests)): ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i> Aucune demande trouvée. 
                                <a href="request.php">Créer votre première demande</a>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Type</th>
                                            <th>Cours</th>
                                            <th>Quantité</th>
                                            <th>Statut</th>
                                            <th>Date</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recent_requests as $request): ?>
                                        <tr>
                                            <td>#<?php echo $request['id']; ?></td>
                                            <td><?php echo htmlspecialchars($request['vm_type_name'] ?: 'Personnalisé'); ?></td>
                                            <td><?php echo htmlspecialchars($request['course_name'] ?: 'Personnel'); ?></td>
                                            <td><?php echo $request['quantity']; ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo get_status_badge_class($request['status']); ?>">
                                                    <i class="<?php echo get_status_icon($request['status']); ?>"></i>
                                                    <?php echo ucfirst($request['status']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo date('d/m/Y H:i', strtotime($request['created_at'])); ?></td>
                                            <td>
                                                <a href="view_request.php?id=<?php echo $request['id']; ?>" 
                                                   class="btn btn-sm btn-outline-primary">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <?php if ($request['status'] == 'deployed'): ?>
                                                    <a href="view_vms.php?request_id=<?php echo $request['id']; ?>" 
                                                       class="btn btn-sm btn-outline-success">
                                                        <i class="fas fa-server"></i>
                                                    </a>
                                                <?php endif; ?>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
