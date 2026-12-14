<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('student');

// Récupérer les VM de l'étudiant
$vms = [];
$sql = "SELECT vi.*, r.purpose, r.is_group_vm, r.group_name 
        FROM vm_instances vi
        LEFT JOIN assignments a ON vi.id = a.vm_instance_id
        LEFT JOIN requests r ON vi.request_id = r.id
        WHERE (a.student_id = ? OR r.requester_id = ?) 
        AND vi.status = 'active'";

if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("ii", $_SESSION['user_id'], $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($vm = $result->fetch_assoc()) {
        $vms[] = $vm;
    }
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoring - Étudiant</title>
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
                <h2><i class="fas fa-chart-line"></i> Monitoring des VM</h2>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active">Monitoring</li>
                    </ol>
                </nav>
            </div>
        </div>

        <?php if (empty($vms)): ?>
            <div class="alert alert-info text-center">
                <i class="fas fa-info-circle fa-3x mb-3"></i>
                <h4>Aucune VM active</h4>
                <p>Vous n'avez aucune machine virtuelle active à surveiller.</p>
            </div>
        <?php else: ?>
            <div class="row">
                <?php foreach ($vms as $vm): ?>
                <div class="col-md-6 mb-4">
                    <div class="card">
                        <div class="card-header">
                            <h5>
                                <i class="fas fa-server"></i> <?php echo htmlspecialchars($vm['name']); ?>
                                <span class="badge bg-<?php echo $vm['is_group_vm'] ? 'info' : 'primary'; ?>">
                                    <?php echo $vm['is_group_vm'] ? 'Groupe' : 'Personnelle'; ?>
                                </span>
                            </h5>
                        </div>
                        <div class="card-body">
                            <?php if ($vm['zabbix_graph_url']): ?>
                                <div class="ratio ratio-16x9">
                                    <iframe src="<?php echo htmlspecialchars($vm['zabbix_graph_url']); ?>" 
                                            title="Monitoring <?php echo htmlspecialchars($vm['name']); ?>"
                                            class="border rounded"></iframe>
                                </div>
                            <?php else: ?>
                                <div class="alert alert-warning">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    Aucun graphique de monitoring disponible pour cette VM
                                </div>
                            <?php endif; ?>
                            
                            <div class="row mt-3">
                                <div class="col-md-6">
                                    <h6><i class="fas fa-info-circle"></i> Informations</h6>
                                    <ul class="list-unstyled">
                                        <li><strong>IP:</strong> <code><?php echo htmlspecialchars($vm['ip_address']); ?></code></li>
                                        <li><strong>Statut:</strong> <span class="badge bg-success">Actif</span></li>
                                        <li><strong>Type:</strong> <?php echo htmlspecialchars($vm['purpose']); ?></li>
                                    </ul>
                                </div>
                                <div class="col-md-6">
                                    <h6><i class="fas fa-tools"></i> Actions rapides</h6>
                                    <div class="btn-group-vertical w-100">
                                        <a href="vm_details.php?id=<?php echo $vm['id']; ?>" 
                                           class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-cog"></i> Gérer la VM
                                        </a>
                                        <a href="<?php echo get_web_service_url($vm['id']); ?>" 
                                           class="btn btn-sm btn-outline-success" target="_blank">
                                            <i class="fas fa-external-link-alt"></i> Accéder au service
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
