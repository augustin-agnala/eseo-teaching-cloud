<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('admin');

// Statistiques générales
$stats = [
    'total_users' => 0,
    'total_professors' => 0,
    'total_students' => 0,
    'total_requests' => 0,
    'pending_requests' => 0,
    'active_vms' => 0,
    'total_courses' => 0
];

// Récupérer les statistiques des utilisateurs
$sql = "SELECT role, COUNT(*) as count FROM users GROUP BY role";
$result = $mysqli->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $stats['total_users'] += $row['count'];
        if ($row['role'] == 'professor') $stats['total_professors'] = $row['count'];
        if ($row['role'] == 'student') $stats['total_students'] = $row['count'];
    }
}

// Statistiques des demandes
$sql = "SELECT status, COUNT(*) as count FROM requests GROUP BY status";
$result = $mysqli->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $stats['total_requests'] += $row['count'];
        if ($row['status'] == 'pending') $stats['pending_requests'] = $row['count'];
    }
}

// VM actives
$sql = "SELECT COUNT(*) as count FROM vm_instances WHERE status = 'active'";
$result = $mysqli->query($sql);
if ($result && $row = $result->fetch_assoc()) {
    $stats['active_vms'] = $row['count'];
}

// Cours totaux
$sql = "SELECT COUNT(*) as count FROM courses";
$result = $mysqli->query($sql);
if ($result && $row = $result->fetch_assoc()) {
    $stats['total_courses'] = $row['count'];
}

// Demandes récentes
$recent_requests = [];
$sql = "SELECT r.id, r.status, r.created_at, r.quantity, r.purpose,
               u.username, u.first_name, u.last_name, u.role,
               vt.name as vm_type, c.name as course_name
        FROM requests r 
        JOIN users u ON r.requester_id = u.id 
        LEFT JOIN vm_types vt ON r.vm_type_id = vt.id 
        LEFT JOIN courses c ON r.course_id = c.id
        ORDER BY r.created_at DESC LIMIT 10";
$result = $mysqli->query($sql);
if ($result) {
    while ($request = $result->fetch_assoc()) {
        $recent_requests[] = $request;
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - Cloud VM Manager</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-danger">
        <div class="container-fluid">
            <a class="navbar-brand" href="#"><i class="fas fa-shield-alt"></i> Admin Panel</a>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text me-3">
                    <i class="fas fa-user-shield"></i> <?php echo htmlspecialchars($_SESSION['first_name'] . ' ' . $_SESSION['last_name']); ?>
                </span>
                <a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt"></i> Déconnexion</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <div class="dashboard-card" style="background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);">
                    <h2><i class="fas fa-tachometer-alt"></i> Dashboard Administrateur</h2>
                    <p class="mb-0">Gestion complète de la plateforme Cloud VM Manager</p>
                </div>
            </div>
        </div>

        <!-- Statistiques -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card stats-card bg-primary text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['total_users']; ?></h3>
                        <p class="mb-0"><i class="fas fa-users"></i> Utilisateurs</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stats-card bg-warning text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['pending_requests']; ?></h3>
                        <p class="mb-0"><i class="fas fa-clock"></i> Demandes en attente</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stats-card bg-success text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['active_vms']; ?></h3>
                        <p class="mb-0"><i class="fas fa-server"></i> VM Actives</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stats-card bg-info text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['total_courses']; ?></h3>
                        <p class="mb-0"><i class="fas fa-book"></i> Cours</p>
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
                            <div class="col-md-2 mb-3">
                                <a href="requests.php" class="btn btn-warning w-100">
                                    <i class="fas fa-file-alt"></i><br>
                                    Gérer les demandes
                                    <?php if ($stats['pending_requests'] > 0): ?>
                                        <span class="badge bg-danger"><?php echo $stats['pending_requests']; ?></span>
                                    <?php endif; ?>
                                </a>
                            </div>
                            <div class="col-md-2 mb-3">
                                <a href="vm_management.php" class="btn btn-success w-100">
                                    <i class="fas fa-server"></i><br>
                                    Gérer les VM
                                </a>
                            </div>
                            <div class="col-md-2 mb-3">
                                <a href="handle_deletion_requests.php" class="btn btn-danger w-100">
                                    <i class="fas fa-trash"></i><br>
                                    Demandes de suppression
                                </a>
                            </div>
                            <div class="col-md-2 mb-3">
                                <a href="users.php" class="btn btn-primary w-100">
                                    <i class="fas fa-users"></i><br>
                                    Gérer les utilisateurs
                                </a>
                            </div>
                            <div class="col-md-2 mb-3">
                                <a href="courses.php" class="btn btn-info w-100">
                                    <i class="fas fa-book"></i><br>
                                    Gérer les cours
                                </a>
                            </div>
                            <div class="col-md-2 mb-3">
                                <a href="vm_types.php" class="btn btn-secondary w-100">
                                    <i class="fas fa-cogs"></i><br>
                                    Types de VM
                                </a>
                            </div>
                            <div class="col-md-2 mb-3">
                                <a href="services.php" class="btn btn-dark w-100">
                                    <i class="fas fa-puzzle-piece"></i><br>
                                    Services
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Détails des statistiques -->
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-chart-pie"></i> Répartition des utilisateurs</h5>
                    </div>
                    <div class="card-body">
                        <div class="row text-center">
                            <div class="col-6">
                                <h4 class="text-primary"><?php echo $stats['total_professors']; ?></h4>
                                <small>Professeurs</small>
                            </div>
                            <div class="col-6">
                                <h4 class="text-success"><?php echo $stats['total_students']; ?></h4>
                                <small>Étudiants</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-chart-bar"></i> Statut des demandes</h5>
                    </div>
                    <div class="card-body">
                        <p><strong>Total:</strong> <?php echo $stats['total_requests']; ?> demandes</p>
                        <p><strong>En attente:</strong> 
                            <span class="badge bg-warning"><?php echo $stats['pending_requests']; ?></span>
                        </p>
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
                        <a href="requests.php" class="btn btn-sm btn-primary">Voir toutes</a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($recent_requests)): ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i> Aucune demande trouvée.
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Demandeur</th>
                                            <th>Type</th>
                                            <th>Configuration</th>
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
                                            <td>
                                                <span class="badge bg-<?php echo $request['role'] == 'professor' ? 'primary' : 'success'; ?>">
                                                    <?php echo ucfirst($request['role']); ?>
                                                </span><br>
                                                <small><?php echo htmlspecialchars($request['first_name'] . ' ' . $request['last_name']); ?></small>
                                            </td>
                                            <td><?php echo ucfirst($request['purpose']); ?></td>
                                            <td>
                                                <?php if ($request['vm_type']): ?>
                                                    <?php echo htmlspecialchars($request['vm_type']); ?>
                                                <?php else: ?>
                                                    <small class="text-muted">Personnalisé</small>
                                                <?php endif; ?>
                                                <?php if ($request['course_name']): ?>
                                                    <br><small class="text-info"><?php echo htmlspecialchars($request['course_name']); ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo $request['quantity']; ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo get_status_badge_class($request['status']); ?>">
                                                    <?php echo ucfirst($request['status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php echo date('d/m/Y', strtotime($request['created_at'])); ?><br>
                                                <small class="text-muted"><?php echo time_ago($request['created_at']); ?></small>
                                            </td>
                                            <td>
                                                <a href="view_request.php?id=<?php echo $request['id']; ?>" 
                                                   class="btn btn-sm btn-outline-primary">
                                                    <i class="fas fa-eye"></i>
                                                </a>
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
