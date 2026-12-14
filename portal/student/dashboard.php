<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('student');

// Statistiques de l'étudiant
$stats = [
    'assigned_vms' => 0,
    'personal_requests' => 0,
    'pending_requests' => 0,
    'active_vms' => 0
];

// VM assignées à l'étudiant
$sql = "SELECT COUNT(DISTINCT a.vm_instance_id) as count 
        FROM assignments a 
        JOIN vm_instances vi ON a.vm_instance_id = vi.id 
        WHERE a.student_id = ? AND vi.status = 'active'";
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['assigned_vms'] = $result->fetch_assoc()['count'];
    $stmt->close();
}

// Demandes personnelles
$sql = "SELECT COUNT(*) as count FROM requests WHERE requester_id = ? AND purpose = 'personal'";
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['personal_requests'] = $result->fetch_assoc()['count'];
    $stmt->close();
}

// Demandes en attente
$sql = "SELECT COUNT(*) as count FROM requests WHERE requester_id = ? AND status = 'pending'";
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['pending_requests'] = $result->fetch_assoc()['count'];
    $stmt->close();
}

// VM actives (assignées + personnelles)
$sql = "SELECT COUNT(DISTINCT vi.id) as count 
        FROM vm_instances vi 
        LEFT JOIN assignments a ON vi.id = a.vm_instance_id
        LEFT JOIN requests r ON vi.request_id = r.id
        WHERE (a.student_id = ? OR r.requester_id = ?) AND vi.status = 'active'";
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("ii", $_SESSION['user_id'], $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['active_vms'] = $result->fetch_assoc()['count'];
    $stmt->close();
}

// Récupérer les VM assignées récemment
$recent_vms = [];
$sql = "SELECT vi.id, vi.name, vi.ip_address, vi.status,
               r.purpose, r.is_group_vm, r.group_name,
               c.name as course_name, c.code as course_code,
               a.assigned_at
        FROM vm_instances vi
        JOIN assignments a ON vi.id = a.vm_instance_id
        JOIN requests r ON vi.request_id = r.id
        LEFT JOIN courses c ON r.course_id = c.id
        WHERE a.student_id = ? AND vi.status = 'active'
        ORDER BY a.assigned_at DESC
        LIMIT 5";

if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($vm = $result->fetch_assoc()) {
        $recent_vms[] = $vm;
    }
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Étudiant - Cloud VM Manager</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-success">
        <div class="container-fluid">
            <a class="navbar-brand" href="#"><i class="fas fa-user-graduate"></i> Espace Étudiant</a>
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
                <div class="dashboard-card" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%);">
                    <h2><i class="fas fa-tachometer-alt"></i> Dashboard Étudiant</h2>
                    <p class="mb-0">Bienvenue dans votre espace de gestion des machines virtuelles</p>
                </div>
            </div>
        </div>

        <!-- Statistiques -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card stats-card bg-primary text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['assigned_vms']; ?></h3>
                        <p class="mb-0"><i class="fas fa-server"></i> VM Assignées</p>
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
                        <h3><?php echo $stats['personal_requests']; ?></h3>
                        <p class="mb-0"><i class="fas fa-file-alt"></i> Demandes perso</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stats-card bg-warning text-white">
                    <div class="card-body text-center">
                        <h3><?php echo $stats['pending_requests']; ?></h3>
                        <p class="mb-0"><i class="fas fa-clock"></i> En attente</p>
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
                                <a href="my_vms.php" class="btn btn-primary w-100">
                                    <i class="fas fa-server"></i><br>
                                    Mes VM
                                </a>
                            </div>
                            <div class="col-md-3 mb-3">
                                <a href="request.php" class="btn btn-success w-100">
                                    <i class="fas fa-plus"></i><br>
                                    Demande personnelle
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
                                <a href="monitoring.php" class="btn btn-warning w-100">
                                    <i class="fas fa-chart-line"></i><br>
                                    Monitoring
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- VM récemment assignées -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5><i class="fas fa-server"></i> Mes VM récentes</h5>
                        <a href="my_vms.php" class="btn btn-sm btn-primary">Voir toutes</a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($recent_vms)): ?>
                            <div class="alert alert-info text-center">
                                <i class="fas fa-info-circle fa-3x mb-3"></i>
                                <h4>Aucune VM assignée</h4>
                                <p>Aucune machine virtuelle ne vous a encore été assignée.</p>
                                <a href="request.php" class="btn btn-success">
                                    <i class="fas fa-plus"></i> Faire une demande personnelle
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="row">
                                <?php foreach ($recent_vms as $vm): ?>
                                <div class="col-md-6 col-lg-4 mb-3">
                                    <div class="card vm-card">
                                        <div class="card-body">
                                            <h6 class="card-title">
                                                <i class="fas fa-server"></i> 
                                                <?php echo htmlspecialchars($vm['name']); ?>
                                                <?php if ($vm['is_group_vm']): ?>
                                                    <span class="badge bg-info">Groupe</span>
                                                <?php endif; ?>
                                            </h6>
                                            <p class="card-text">
                                                <strong>IP:</strong> <code><?php echo htmlspecialchars($vm['ip_address']); ?></code><br>
                                                <strong>Cours:</strong> 
                                                <?php if ($vm['course_name']): ?>
                                                    <?php echo htmlspecialchars($vm['course_name']); ?>
                                                <?php else: ?>
                                                    <span class="text-muted">Personnel</span>
                                                <?php endif; ?>
                                                <br>
                                                <strong>Statut:</strong> 
                                                <span class="badge bg-<?php echo get_status_badge_class($vm['status']); ?>">
                                                    <?php echo ucfirst($vm['status']); ?>
                                                </span>
                                            </p>
                                            <div class="btn-group w-100" role="group">
                                                <a href="vm_details.php?id=<?php echo $vm['id']; ?>" 
                                                   class="btn btn-sm btn-primary">
                                                    <i class="fas fa-eye"></i> Détails
                                                </a>
                                                <a href="../download_ssh_key.php?vm_id=<?php echo $vm['id']; ?>&type=private" 
                                                   class="btn btn-sm btn-success">
                                                    <i class="fas fa-download"></i> SSH
                                                </a>
                                            </div>
                                        </div>
                                        <div class="card-footer">
                                            <small class="text-muted">
                                                Assignée le <?php echo date('d/m/Y', strtotime($vm['assigned_at'])); ?>
                                            </small>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
