<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('student');

$vm_id = (int)$_GET['id'];

// Vérifier que l'étudiant a accès à cette VM
$sql = "SELECT vi.*, r.purpose, r.is_group_vm, r.group_name,
               a.assigned_at, u.first_name as assigned_by_first, u.last_name as assigned_by_last
        FROM vm_instances vi
        LEFT JOIN assignments a ON vi.id = a.vm_instance_id
        LEFT JOIN requests r ON vi.request_id = r.id
        LEFT JOIN users u ON a.assigned_by = u.id
        WHERE vi.id = ? AND (a.student_id = ? OR r.requester_id = ?)";

$vm = null;
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("iii", $vm_id, $_SESSION['user_id'], $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $vm = $result->fetch_assoc();
    $stmt->close();
}

if (!$vm) {
    redirect('my_vms.php');
}

// Récupérer les services web
$web_services = get_vm_web_services($vm_id);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Détails VM - Étudiant</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-success">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-user-graduate"></i> Étudiant</a>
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
                    <i class="fas fa-server"></i> <?php echo htmlspecialchars($vm['name']); ?>
                    <span class="badge bg-<?php echo get_status_badge_class($vm['status']); ?>">
                        <?php echo ucfirst($vm['status']); ?>
                    </span>
                </h2>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="my_vms.php">Mes VM</a></li>
                        <li class="breadcrumb-item active">Détails</li>
                    </ol>
                </nav>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-info-circle"></i> Informations techniques</h5>
                    </div>
                    <div class="card-body">
                        <table class="table table-borderless">
                            <tr>
                                <td><strong>IP:</strong></td>
                                <td><code><?php echo htmlspecialchars($vm['ip_address']); ?></code></td>
                            </tr>
                            <tr>
                                <td><strong>SSH Port:</strong></td>
                                <td>22</td>
                            </tr>
                            <tr>
                                <td><strong>Clés SSH:</strong></td>
                                <td>
                                    <div class="btn-group">
                                        <a href="../download_ssh_key.php?vm_id=<?php echo $vm['id']; ?>&type=private" 
                                           class="btn btn-sm btn-success">
                                            <i class="fas fa-download"></i> Privée
                                        </a>
                                        <a href="../download_ssh_key.php?vm_id=<?php echo $vm['id']; ?>&type=public" 
                                           class="btn btn-sm btn-info">
                                            <i class="fas fa-download"></i> Publique
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <tr>
                                <td><strong>Type:</strong></td>
                                <td>
                                    <?php if ($vm['is_group_vm']): ?>
                                        <span class="badge bg-info">Groupe</span> 
                                        <?php echo htmlspecialchars($vm['group_name']); ?>
                                    <?php else: ?>
                                        <span class="badge bg-primary">Personnelle</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-link"></i> Accès rapides</h5>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($web_services)): ?>
                            <div class="list-group">
                                <?php foreach ($web_services as $service): ?>
                                    <a href="<?php echo htmlspecialchars($service['url']); ?>" 
                                       class="list-group-item list-group-item-action"
                                       target="_blank">
                                        <i class="fas fa-external-link-alt me-2"></i>
                                        <?php echo htmlspecialchars($service['name']); ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i>
                                Aucun service web configuré sur cette VM
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mt-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-chart-line"></i> Monitoring</h5>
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
                                Aucun graphique de monitoring disponible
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
