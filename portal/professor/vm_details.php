<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('professor');

$vm_id = (int)$_GET['id'];

// Récupérer les infos de la VM + tous les étudiants assignés (GROUP_CONCAT)
$sql = "SELECT vi.*, r.purpose, r.notes, r.created_at as request_created,
               vt.name as vm_type_name, c.name as course_name, c.code as course_code,
               r.ssh_access_blocked, r.is_group_vm, r.group_name,
               GROUP_CONCAT(CONCAT(student.first_name, ' ', student.last_name, ' (', student.username, ')') SEPARATOR ', ') as assigned_students
        FROM vm_instances vi
        JOIN requests r ON vi.request_id = r.id
        LEFT JOIN vm_types vt ON r.vm_type_id = vt.id
        LEFT JOIN courses c ON r.course_id = c.id
        LEFT JOIN assignments a ON vi.id = a.vm_instance_id
        LEFT JOIN users student ON a.student_id = student.id
        WHERE vi.id = ? AND r.requester_id = ?
        GROUP BY vi.id";

$vm = null;
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("ii", $vm_id, $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $vm = $result->fetch_assoc();
    $stmt->close();
}

if (!$vm) {
    echo '<div class="alert alert-danger">VM non trouvée.</div>';
    exit;
}

$monitoring_data = get_vm_monitoring_data($vm_id);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Détails VM - Professeur</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
<div class="container mt-4">
    <h2><i class="fas fa-server"></i> Détails de la VM <span class="text-primary"><?php echo htmlspecialchars($vm['name']); ?></span></h2>
    <div class="row">
        <!-- Infos générales et étudiants assignés -->
        <div class="col-md-6">
            <div class="card mb-4">
                <div class="card-header"><i class="fas fa-info-circle"></i> Informations générales</div>
                <div class="card-body">
                    <table class="table table-sm">
                        <tr><td><strong>Nom:</strong></td><td><?php echo htmlspecialchars($vm['name']); ?></td></tr>
                        <tr><td><strong>IP:</strong></td><td><code><?php echo htmlspecialchars($vm['ip_address']); ?></code></td></tr>
                        <tr><td><strong>Statut:</strong></td>
                            <td><span class="badge bg-<?php echo get_status_badge_class($vm['status']); ?>">
                                <?php echo ucfirst($vm['status']); ?>
                            </span></td></tr>
                        <tr><td><strong>Type:</strong></td><td><?php echo htmlspecialchars($vm['vm_type_name'] ?: 'Personnalisé'); ?></td></tr>
                        <tr><td><strong>Créée le:</strong></td><td><?php echo date('d/m/Y H:i', strtotime($vm['created_at'])); ?></td></tr>
                    </table>
                </div>
            </div>
            <?php if ($vm['is_group_vm']): ?>
            <div class="card mb-4">
                <div class="card-header"><i class="fas fa-users"></i> Étudiants assignés</div>
                <div class="card-body">
                    <?php if ($vm['assigned_students']): ?>
                        <?php echo htmlspecialchars($vm['assigned_students']); ?>
                    <?php else: ?>
                        <span class="text-muted">Aucun étudiant assigné</span>
                    <?php endif; ?>
                </div>
            </div>
            <?php elseif ($vm['assigned_students']): ?>
            <div class="card mb-4">
                <div class="card-header"><i class="fas fa-user-graduate"></i> Assignée à</div>
                <div class="card-body">
                    <?php echo htmlspecialchars($vm['assigned_students']); ?>
                </div>
            </div>
            <?php endif; ?>
            <?php if ($vm['course_name']): ?>
            <div class="card mb-4">
                <div class="card-header"><i class="fas fa-book"></i> Cours</div>
                <div class="card-body">
                    <strong>Nom :</strong> <?php echo htmlspecialchars($vm['course_name']); ?><br>
                    <strong>Code :</strong> <?php echo htmlspecialchars($vm['course_code']); ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <!-- Monitoring et graphique -->
        <div class="col-md-6">
            <div class="card mb-4">
                <div class="card-header"><i class="fas fa-chart-line"></i> Monitoring</div>
                <div class="card-body">
                    <div class="mb-2">
                        <small>CPU: <?php echo $monitoring_data['cpu_usage']; ?>%</small>
                        <div class="progress" style="height: 10px;">
                            <div class="progress-bar bg-<?php echo $monitoring_data['cpu_usage'] > 70 ? 'danger' : 'success'; ?>" 
                                 style="width: <?php echo $monitoring_data['cpu_usage']; ?>%"></div>
                        </div>
                    </div>
                    <div class="mb-2">
                        <small>RAM: <?php echo $monitoring_data['memory_usage']; ?>%</small>
                        <div class="progress" style="height: 10px;">
                            <div class="progress-bar bg-info" style="width: <?php echo $monitoring_data['memory_usage']; ?>%"></div>
                        </div>
                    </div>
                    <small class="text-muted">Dernière mise à jour: <?php echo $monitoring_data['last_update']; ?></small>
                </div>
            </div>
            <div class="card mb-4">
                <div class="card-header"><i class="fas fa-chart-bar"></i> Graphique Zabbix</div>
                <div class="card-body">
                    <?php if ($monitoring_data['graph_url'] && $monitoring_data['graph_url'] !== '#'): ?>
                        <iframe src="<?php echo htmlspecialchars($monitoring_data['graph_url']); ?>" style="width:100%;height:220px;border:1px solid #ccc;"></iframe>
                    <?php else: ?>
                        <div class="alert alert-info">Aucun graphique disponible</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <!-- Actions -->
    <div class="row mt-3">
        <div class="col-12">
            <div class="card">
                <div class="card-header"><i class="fas fa-tools"></i> Actions</div>
                <div class="card-body">
                    <div class="d-flex gap-2 flex-wrap">
                        <?php if (!$vm['ssh_access_blocked'] && $vm['status'] == 'active'): ?>
                            <a href="../download_ssh_key.php?vm_id=<?php echo $vm['id']; ?>&type=private" class="btn btn-sm btn-success">
                                <i class="fas fa-download"></i> Clé privée
                            </a>
                            <a href="../download_ssh_key.php?vm_id=<?php echo $vm['id']; ?>&type=public" class="btn btn-sm btn-info">
                                <i class="fas fa-download"></i> Clé publique
                            </a>
                        <?php else: ?>
                            <span class="text-muted">Accès SSH bloqué</span>
                        <?php endif; ?>
                        <?php if ($monitoring_data['graph_url'] && $monitoring_data['graph_url'] !== '#'): ?>
                            <a href="<?php echo htmlspecialchars($monitoring_data['graph_url']); ?>" class="btn btn-sm btn-warning" target="_blank">
                                <i class="fas fa-external-link-alt"></i> Zabbix
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
