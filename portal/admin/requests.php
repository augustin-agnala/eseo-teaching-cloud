<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('admin');

$message = '';

// Traitement des actions (approuver/rejeter)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $request_id = (int)$_POST['request_id'];
    $action = $_POST['action'];
    $admin_comment = sanitize_input($_POST['admin_comment'] ?? '');
    
    if ($action == 'approve') {
        $sql = "UPDATE requests SET status = 'approved', admin_comment = ?, processed_by = ?, approved_at = NOW() WHERE id = ?";
        $new_status = 'approved';
    } elseif ($action == 'reject') {
        $sql = "UPDATE requests SET status = 'rejected', admin_comment = ?, processed_by = ? WHERE id = ?";
        $new_status = 'rejected';
    }
    
    if (isset($sql)) {
        if ($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param("sii", $admin_comment, $_SESSION['user_id'], $request_id);
            if ($stmt->execute()) {
                $message = '<div class="alert alert-success">Demande ' . ($new_status == 'approved' ? 'approuvée' : 'rejetée') . ' avec succès!</div>';
                
                // Si approuvée, générer le fichier JSON et créer les VM
                if ($new_status == 'approved') {
                    if (create_vm_instances($request_id, $mysqli)) {
                        $message .= '<div class="alert alert-info">Fichier de configuration JSON généré. Les VM sont en cours de provisioning.</div>';
                    } else {
                        $message .= '<div class="alert alert-warning">Erreur lors de la génération du fichier de configuration.</div>';
                    }
                }
            } else {
                $message = '<div class="alert alert-danger">Erreur lors du traitement de la demande.</div>';
            }
            $stmt->close();
        }
    }
}

// Récupérer toutes les demandes
$filter_status = $_GET['status'] ?? '';
$filter_role = $_GET['role'] ?? '';

$sql = "SELECT r.*, u.username, u.first_name, u.last_name, u.role as user_role,
               vt.name as vm_type_name, c.name as course_name, c.code as course_code,
               admin.first_name as admin_first_name, admin.last_name as admin_last_name
        FROM requests r 
        JOIN users u ON r.requester_id = u.id 
        LEFT JOIN vm_types vt ON r.vm_type_id = vt.id 
        LEFT JOIN courses c ON r.course_id = c.id
        LEFT JOIN users admin ON r.processed_by = admin.id
        WHERE 1=1";

$params = [];
$types = "";

if ($filter_status) {
    $sql .= " AND r.status = ?";
    $params[] = $filter_status;
    $types .= "s";
}

if ($filter_role) {
    $sql .= " AND u.role = ?";
    $params[] = $filter_role;
    $types .= "s";
}

$sql .= " ORDER BY r.created_at DESC";

$requests = [];
if ($stmt = $mysqli->prepare($sql)) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($request = $result->fetch_assoc()) {
        $requests[] = $request;
    }
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Demandes - Admin</title>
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
        <div class="row">
            <div class="col-12">
                <h2><i class="fas fa-file-alt"></i> Gestion des Demandes</h2>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active">Demandes</li>
                    </ol>
                </nav>
            </div>
        </div>

        <?php echo $message; ?>

        <!-- Filtres -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Filtrer par statut:</label>
                                <select name="status" class="form-select">
                                    <option value="">Tous les statuts</option>
                                    <option value="pending" <?php echo $filter_status == 'pending' ? 'selected' : ''; ?>>En attente</option>
                                    <option value="approved" <?php echo $filter_status == 'approved' ? 'selected' : ''; ?>>Approuvées</option>
                                    <option value="rejected" <?php echo $filter_status == 'rejected' ? 'selected' : ''; ?>>Rejetées</option>
                                    <option value="provisioning" <?php echo $filter_status == 'provisioning' ? 'selected' : ''; ?>>En provisioning</option>
                                    <option value="deployed" <?php echo $filter_status == 'deployed' ? 'selected' : ''; ?>>Déployées</option>
                                    <option value="closed" <?php echo $filter_status == 'closed' ? 'selected' : ''; ?>>Fermées</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Filtrer par rôle:</label>
                                <select name="role" class="form-select">
                                    <option value="">Tous les rôles</option>
                                    <option value="professor" <?php echo $filter_role == 'professor' ? 'selected' : ''; ?>>Professeurs</option>
                                    <option value="student" <?php echo $filter_role == 'student' ? 'selected' : ''; ?>>Étudiants</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">&nbsp;</label>
                                <div>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-filter"></i> Filtrer
                                    </button>
                                    <a href="requests.php" class="btn btn-secondary">
                                        <i class="fas fa-times"></i> Reset
                                    </a>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Liste des demandes -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-list"></i> Liste des demandes (<?php echo count($requests); ?>)</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($requests)): ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i> Aucune demande trouvée avec les filtres sélectionnés.
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Demandeur</th>
                                            <th>Type/Cours</th>
                                            <th>Configuration</th>
                                            <th>Quantité</th>
                                            <th>Statut</th>
                                            <th>Date</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($requests as $request): ?>
                                        <tr>
                                            <td>#<?php echo $request['id']; ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $request['user_role'] == 'professor' ? 'primary' : 'success'; ?>">
                                                    <?php echo ucfirst($request['user_role']); ?>
                                                </span><br>
                                                <strong><?php echo htmlspecialchars($request['first_name'] . ' ' . $request['last_name']); ?></strong><br>
                                                <small class="text-muted"><?php echo htmlspecialchars($request['username']); ?></small>
                                            </td>
                                            <td>
                                                <strong><?php echo ucfirst($request['purpose']); ?></strong><br>
                                                <?php if ($request['course_name']): ?>
                                                    <small class="text-info">
                                                        <i class="fas fa-book"></i> 
                                                        <?php echo htmlspecialchars($request['course_name']); ?>
                                                        (<?php echo htmlspecialchars($request['course_code']); ?>)
                                                    </small>
                                                <?php else: ?>
                                                    <small class="text-muted">Personnel</small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($request['vm_type_name']): ?>
                                                    <strong><?php echo htmlspecialchars($request['vm_type_name']); ?></strong>
                                                <?php else: ?>
                                                    <strong>Personnalisé</strong><br>
                                                    <small>
                                                        <?php echo $request['custom_cpu']; ?> CPU, 
                                                        <?php echo $request['custom_ram']; ?> MB, 
                                                        <?php echo $request['custom_disk']; ?> GB
                                                    </small>
                                                    <?php if ($request['custom_os']): ?>
                                                        <br><small><?php echo htmlspecialchars($request['custom_os']); ?></small>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo $request['quantity']; ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo get_status_badge_class($request['status']); ?>">
                                                    <i class="<?php echo get_status_icon($request['status']); ?>"></i>
                                                    <?php echo ucfirst($request['status']); ?>
                                                </span>
                                                <?php if ($request['admin_first_name']): ?>
                                                    <br><small class="text-muted">
                                                        Par: <?php echo htmlspecialchars($request['admin_first_name'] . ' ' . $request['admin_last_name']); ?>
                                                    </small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php echo date('d/m/Y H:i', strtotime($request['created_at'])); ?><br>
                                                <small class="text-muted"><?php echo time_ago($request['created_at']); ?></small>
                                            </td>
                                            <td>
                                                <div class="btn-group-vertical" role="group">
                                                    <a href="view_request.php?id=<?php echo $request['id']; ?>" 
                                                            class="btn btn-sm btn-outline-primary">
                                                        <i class="fas fa-eye"></i> Voir
                                                    </a>
                                                    <?php if ($request['status'] == 'pending'): ?>
                                                        <button class="btn btn-sm btn-success" 
                                                                onclick="processRequest(<?php echo $request['id']; ?>, 'approve')">
                                                            <i class="fas fa-check"></i> Approuver
                                                        </button>
                                                        <button class="btn btn-sm btn-danger" 
                                                                onclick="processRequest(<?php echo $request['id']; ?>, 'reject')">
                                                            <i class="fas fa-times"></i> Rejeter
                                                        </button>
                                                    <?php endif; ?>
                                                    <?php if ($request['json_file_path'] && file_exists($request['json_file_path'])): ?>
                                                        <a href="view_json.php?request_id=<?php echo $request['id']; ?>" 
                                                           class="btn btn-sm btn-outline-info" target="_blank">
                                                            <i class="fas fa-file-code"></i> JSON
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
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

    <!-- Modal de traitement -->
    <div class="modal fade" id="processModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title" id="processModalTitle">Traiter la demande</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="request_id" id="processRequestId">
                        <input type="hidden" name="action" id="processAction">
                        
                        <div class="mb-3">
                            <label class="form-label">Commentaire administrateur:</label>
                            <textarea name="admin_comment" class="form-control" rows="3" 
                                      placeholder="Ajoutez un commentaire (optionnel)"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="btn" id="processSubmitBtn">Confirmer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function processRequest(requestId, action) {
            document.getElementById('processRequestId').value = requestId;
            document.getElementById('processAction').value = action;
            
            const modal = new bootstrap.Modal(document.getElementById('processModal'));
            const title = document.getElementById('processModalTitle');
            const submitBtn = document.getElementById('processSubmitBtn');
            
            if (action === 'approve') {
                title.textContent = 'Approuver la demande';
                submitBtn.textContent = 'Approuver';
                submitBtn.className = 'btn btn-success';
            } else {
                title.textContent = 'Rejeter la demande';
                submitBtn.textContent = 'Rejeter';
                submitBtn.className = 'btn btn-danger';
            }
            
            modal.show();
        }
        
        function viewRequest(requestId) {
            window.open(`view_request.php?id=${requestId}`, '_blank');
        }
    </script>
</body>
</html>
