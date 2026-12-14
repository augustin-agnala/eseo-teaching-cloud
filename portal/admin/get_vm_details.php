<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('admin');

$vm_id = (int)$_GET['id'];

// Récupérer les détails complets de la VM
$sql = "SELECT vi.*, r.purpose, r.notes, r.created_at as request_created,
               u.username, u.first_name, u.last_name, u.role as requester_role,
               vt.name as vm_type_name, c.name as course_name, c.code as course_code,
               student.first_name as student_first_name, student.last_name as student_last_name,
               student.username as student_username, student.email as student_email
        FROM vm_instances vi
        JOIN requests r ON vi.request_id = r.id
        JOIN users u ON r.requester_id = u.id
        LEFT JOIN vm_types vt ON r.vm_type_id = vt.id
        LEFT JOIN courses c ON r.course_id = c.id
        LEFT JOIN assignments a ON vi.id = a.vm_instance_id
        LEFT JOIN users student ON a.student_id = student.id
        WHERE vi.id = ?";

$vm = null;
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $vm_id);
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

<div class="row">
    <div class="col-md-6">
        <h6><i class="fas fa-info-circle"></i> Informations générales</h6>
        <table class="table table-sm">
            <tr><td><strong>Nom:</strong></td><td><?php echo htmlspecialchars($vm['name']); ?></td></tr>
            <tr><td><strong>IP:</strong></td><td><code><?php echo htmlspecialchars($vm['ip_address']); ?></code></td></tr>
            <tr><td><strong>Statut:</strong></td><td><span class="badge bg-<?php echo get_status_badge_class($vm['status']); ?>"><?php echo ucfirst($vm['status']); ?></span></td></tr>
            <tr><td><strong>Type:</strong></td><td><?php echo htmlspecialchars($vm['vm_type_name'] ?: 'Personnalisé'); ?></td></tr>
            <tr><td><strong>Créée le:</strong></td><td><?php echo date('d/m/Y H:i', strtotime($vm['created_at'])); ?></td></tr>
        </table>
        
        <h6><i class="fas fa-user"></i> Demandeur</h6>
        <table class="table table-sm">
            <tr><td><strong>Nom:</strong></td><td><?php echo htmlspecialchars($vm['first_name'] . ' ' . $vm['last_name']); ?></td></tr>
            <tr><td><strong>Username:</strong></td><td><?php echo htmlspecialchars($vm['username']); ?></td></tr>
            <tr><td><strong>Rôle:</strong></td><td><span class="badge bg-<?php echo $vm['requester_role'] == 'professor' ? 'primary' : 'success'; ?>"><?php echo ucfirst($vm['requester_role']); ?></span></td></tr>
        </table>
    </div>
    
    <div class="col-md-6">
        <?php if ($vm['student_first_name']): ?>
        <h6><i class="fas fa-user-graduate"></i> Assignée à</h6>
        <table class="table table-sm">
            <tr><td><strong>Nom:</strong></td><td><?php echo htmlspecialchars($vm['student_first_name'] . ' ' . $vm['student_last_name']); ?></td></tr>
            <tr><td><strong>Username:</strong></td><td><?php echo htmlspecialchars($vm['student_username']); ?></td></tr>
            <tr><td><strong>Email:</strong></td><td><?php echo htmlspecialchars($vm['student_email']); ?></td></tr>
        </table>
        <?php endif; ?>
        
        <?php if ($vm['course_name']): ?>
        <h6><i class="fas fa-book"></i> Cours</h6>
        <table class="table table-sm">
            <tr><td><strong>Nom:</strong></td><td><?php echo htmlspecialchars($vm['course_name']); ?></td></tr>
            <tr><td><strong>Code:</strong></td><td><?php echo htmlspecialchars($vm['course_code']); ?></td></tr>
        </table>
        <?php endif; ?>
        
        <h6><i class="fas fa-chart-line"></i> Monitoring</h6>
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

<div class="row mt-3">
    <div class="col-12">
        <h6><i class="fas fa-tools"></i> Actions</h6>
        <div class="d-flex gap-2">
            <a href="../download_ssh_key.php?vm_id=<?php echo $vm['id']; ?>&type=private" class="btn btn-sm btn-success">
                <i class="fas fa-download"></i> Clé privée
            </a>
            <a href="../download_ssh_key.php?vm_id=<?php echo $vm['id']; ?>&type=public" class="btn btn-sm btn-info">
                <i class="fas fa-download"></i> Clé publique
            </a>
            <?php if ($vm['zabbix_graph_url']): ?>
            <a href="<?php echo htmlspecialchars($vm['zabbix_graph_url']); ?>" class="btn btn-sm btn-warning" target="_blank">
                <i class="fas fa-external-link-alt"></i> Zabbix
            </a>
            <?php endif; ?>
        </div>
    </div>
</div>
