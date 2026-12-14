<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('admin');

$message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $request_id = (int)$_POST['request_id'];
    $action = $_POST['action'];
    
    if ($action == 'approve_deletion') {
        // Sélectionner toutes les VM de la demande
        $sql = "SELECT vi.id, vi.ip_address, vi.name, vi.ssh_private_key_path, vi.ssh_public_key_path 
                FROM vm_instances vi 
                JOIN requests r ON vi.request_id = r.id 
                WHERE r.id = ?";
        $vms = [];
        if ($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param("i", $request_id);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($vm = $result->fetch_assoc()) {
                // Libérer l'IP
                $sql_ip = "UPDATE ip_pool SET is_used = FALSE, vm_instance_id = NULL, assigned_at = NULL WHERE ip_address = ?";
                $stmt_ip = $mysqli->prepare($sql_ip);
                $stmt_ip->bind_param("s", $vm['ip_address']);
                $stmt_ip->execute();
                $stmt_ip->close();

                // Supprimer les assignations
                $sql_assign = "DELETE FROM assignments WHERE vm_instance_id = ?";
                $stmt_assign = $mysqli->prepare($sql_assign);
                $stmt_assign->bind_param("i", $vm['id']);
                $stmt_assign->execute();
                $stmt_assign->close();

                // Nettoyer les fichiers de clés SSH
                cleanup_vm_files($vm['id']);

                // Marquer la VM comme terminée (pour garder une trace)
                $sql_term = "UPDATE vm_instances SET status = 'terminated' WHERE id = ?";
                $stmt_term = $mysqli->prepare($sql_term);
                $stmt_term->bind_param("i", $vm['id']);
                $stmt_term->execute();
                $stmt_term->close();

                $vms[] = [
                    'name' => $vm['name'],
                    'ip_address' => $vm['ip_address'],
                    'ssh_private_key_path' => $vm['ssh_private_key_path'],
                    'ssh_public_key_path' => $vm['ssh_public_key_path']
                ];
            }
            $stmt->close();
        }

        // Générer l'ordre de suppression JSON (un seul fichier par demande)
        if (!empty($vms)) {
            $order = [
                'request_id' => $request_id,
                'deleted_at' => date('Y-m-d H:i:s'),
                'vms' => $vms
            ];
            $deletion_dir = '/var/www/webapp/deletion_orders';
            if (!is_dir($deletion_dir)) {
                mkdir($deletion_dir, 0777, true);
            }
            $order_file = $deletion_dir . '/order_' . $request_id . '.json';
            file_put_contents($order_file, json_encode($order, JSON_PRETTY_PRINT));
        }

        // Marquer la demande comme fermée
        $sql_req = "UPDATE requests SET status = 'closed', deletion_requested = FALSE WHERE id = ?";
        $stmt_req = $mysqli->prepare($sql_req);
        $stmt_req->bind_param("i", $request_id);
        $stmt_req->execute();
        $stmt_req->close();

        $message = '<div class="alert alert-success">VM supprimée avec succès</div>';
    }
}

// Récupérer les demandes de suppression
$deletion_requests = [];
$sql = "SELECT r.*, u.first_name, u.last_name, COUNT(vi.id) as vm_count
        FROM requests r
        JOIN users u ON r.requester_id = u.id
        LEFT JOIN vm_instances vi ON r.id = vi.request_id
        WHERE r.deletion_requested = TRUE
        GROUP BY r.id";

$result = $mysqli->query($sql);
while ($row = $result->fetch_assoc()) {
    $deletion_requests[] = $row;
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demandes de Suppression - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-danger">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-shield-alt"></i> Admin Panel</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt"></i> Déconnexion</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <h2><i class="fas fa-trash-alt"></i> Demandes de Suppression de VM</h2>
        
        <?php echo $message; ?>
        
        <?php if (empty($deletion_requests)): ?>
            <div class="alert alert-info">Aucune demande de suppression en attente</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Demandeur</th>
                            <th>Raison</th>
                            <th>VM concernées</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($deletion_requests as $req): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($req['first_name'] . ' ' . $req['last_name']); ?></td>
                            <td><?php echo htmlspecialchars($req['deletion_reason']); ?></td>
                            <td><?php echo $req['vm_count']; ?> VM(s)</td>
                            <td><?php echo date('d/m/Y', strtotime($req['created_at'])); ?></td>
                            <td>
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="request_id" value="<?php echo $req['id']; ?>">
                                    <input type="hidden" name="action" value="approve_deletion">
                                    <button type="submit" class="btn btn-danger btn-sm" 
                                            onclick="return confirm('Confirmer la suppression ?')">
                                        <i class="fas fa-check"></i> Approuver
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
