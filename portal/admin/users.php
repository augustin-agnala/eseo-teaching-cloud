<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('admin');

$message = '';

// Traitement des actions (ajouter/modifier/supprimer utilisateur)
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        $action = $_POST['action'];
        
        if ($action == 'add') {
            $username = sanitize_input($_POST['username']);
            $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
            $role = sanitize_input($_POST['role']);
            $email = sanitize_input($_POST['email']);
            $first_name = sanitize_input($_POST['first_name']);
            $last_name = sanitize_input($_POST['last_name']);
            $external_id = sanitize_input($_POST['external_id']);
            
            $sql = "INSERT INTO users (username, password, role, email, first_name, last_name, external_id) VALUES (?, ?, ?, ?, ?, ?, ?)";
            if ($stmt = $mysqli->prepare($sql)) {
                $stmt->bind_param("sssssss", $username, $password, $role, $email, $first_name, $last_name, $external_id);
                if ($stmt->execute()) {
                    $message = '<div class="alert alert-success">Utilisateur ajouté avec succès!</div>';
                } else {
                    $message = '<div class="alert alert-danger">Erreur lors de l\'ajout: ' . $stmt->error . '</div>';
                }
                $stmt->close();
            }
        } elseif ($action == 'edit') {
            $user_id = (int)$_POST['user_id'];
            $username = sanitize_input($_POST['username']);
            $role = sanitize_input($_POST['role']);
            $email = sanitize_input($_POST['email']);
            $first_name = sanitize_input($_POST['first_name']);
            $last_name = sanitize_input($_POST['last_name']);
            $external_id = sanitize_input($_POST['external_id']);
            
            $sql = "UPDATE users SET username = ?, role = ?, email = ?, first_name = ?, last_name = ?, external_id = ? WHERE id = ?";
            if ($stmt = $mysqli->prepare($sql)) {
                $stmt->bind_param("ssssssi", $username, $role, $email, $first_name, $last_name, $external_id, $user_id);
                if ($stmt->execute()) {
                    $message = '<div class="alert alert-success">Utilisateur modifié avec succès!</div>';
                } else {
                    $message = '<div class="alert alert-danger">Erreur lors de la modification.</div>';
                }
                $stmt->close();
            }
            
            // Changer le mot de passe si fourni
            if (!empty($_POST['new_password'])) {
                $new_password = password_hash($_POST['new_password'], PASSWORD_DEFAULT);
                $sql = "UPDATE users SET password = ? WHERE id = ?";
                if ($stmt = $mysqli->prepare($sql)) {
                    $stmt->bind_param("si", $new_password, $user_id);
                    $stmt->execute();
                    $stmt->close();
                }
            }
        } elseif ($action == 'delete') {
            $user_id = (int)$_POST['user_id'];
            
            // Vérifier qu'on ne supprime pas l'admin actuel
            if ($user_id != $_SESSION['user_id']) {
                $sql = "DELETE FROM users WHERE id = ?";
                if ($stmt = $mysqli->prepare($sql)) {
                    $stmt->bind_param("i", $user_id);
                    if ($stmt->execute()) {
                        $message = '<div class="alert alert-success">Utilisateur supprimé avec succès!</div>';
                    } else {
                        $message = '<div class="alert alert-danger">Erreur lors de la suppression.</div>';
                    }
                    $stmt->close();
                }
            } else {
                $message = '<div class="alert alert-danger">Vous ne pouvez pas supprimer votre propre compte!</div>';
            }
        }
    }
}

// Récupérer tous les utilisateurs
$filter_role = $_GET['role'] ?? '';
$search = $_GET['search'] ?? '';

$sql = "SELECT u.*, 
               COUNT(DISTINCT r.id) as total_requests,
               COUNT(DISTINCT c.id) as total_courses,
               COUNT(DISTINCT a.id) as assigned_vms
        FROM users u 
        LEFT JOIN requests r ON u.id = r.requester_id 
        LEFT JOIN courses c ON u.id = c.professor_id 
        LEFT JOIN assignments a ON u.id = a.student_id
        WHERE 1=1";

$params = [];
$types = "";

if ($filter_role) {
    $sql .= " AND u.role = ?";
    $params[] = $filter_role;
    $types .= "s";
}

if ($search) {
    $sql .= " AND (u.username LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
    $types .= "ssss";
}

$sql .= " GROUP BY u.id ORDER BY u.created_at DESC";

$users = [];
if ($stmt = $mysqli->prepare($sql)) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($user = $result->fetch_assoc()) {
        $users[] = $user;
    }
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Utilisateurs - Admin</title>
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
                <h2><i class="fas fa-users"></i> Gestion des Utilisateurs</h2>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active">Utilisateurs</li>
                    </ol>
                </nav>
            </div>
        </div>

        <?php echo $message; ?>

        <!-- Filtres et recherche -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-8">
                                <form method="GET" class="row g-3">
                                    <div class="col-md-4">
                                        <select name="role" class="form-select">
                                            <option value="">Tous les rôles</option>
                                            <option value="admin" <?php echo $filter_role == 'admin' ? 'selected' : ''; ?>>Administrateurs</option>
                                            <option value="professor" <?php echo $filter_role == 'professor' ? 'selected' : ''; ?>>Professeurs</option>
                                            <option value="student" <?php echo $filter_role == 'student' ? 'selected' : ''; ?>>Étudiants</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <input type="text" name="search" class="form-control" 
                                               placeholder="Rechercher par nom, email, username..." 
                                               value="<?php echo htmlspecialchars($search); ?>">
                                    </div>
                                    <div class="col-md-2">
                                        <button type="submit" class="btn btn-primary w-100">
                                            <i class="fas fa-search"></i>
                                        </button>
                                    </div>
                                </form>
                            </div>
                            <div class="col-md-4 text-end">
                                <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addUserModal">
                                    <i class="fas fa-plus"></i> Ajouter un utilisateur
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Liste des utilisateurs -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-list"></i> Liste des utilisateurs (<?php echo count($users); ?>)</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Utilisateur</th>
                                        <th>Rôle</th>
                                        <th>Contact</th>
                                        <th>Statistiques</th>
                                        <th>Inscription</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($users as $user): ?>
                                    <tr>
                                        <td>#<?php echo $user['id']; ?></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></strong><br>
                                            <small class="text-muted">@<?php echo htmlspecialchars($user['username']); ?></small>
                                            <?php if ($user['external_id']): ?>
                                                <br><small class="text-info">ID: <?php echo htmlspecialchars($user['external_id']); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $user['role'] == 'admin' ? 'danger' : 
                                                    ($user['role'] == 'professor' ? 'primary' : 'success'); 
                                            ?>">
                                                <i class="fas fa-<?php 
                                                    echo $user['role'] == 'admin' ? 'shield-alt' : 
                                                        ($user['role'] == 'professor' ? 'chalkboard-teacher' : 'user-graduate'); 
                                                ?>"></i>
                                                <?php echo ucfirst($user['role']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($user['email']); ?>
                                        </td>
                                        <td>
                                            <?php if ($user['role'] == 'professor'): ?>
                                                <small>
                                                    <i class="fas fa-file-alt"></i> <?php echo $user['total_requests']; ?> demandes<br>
                                                    <i class="fas fa-book"></i> <?php echo $user['total_courses']; ?> cours
                                                </small>
                                            <?php elseif ($user['role'] == 'student'): ?>
                                                <small>
                                                    <i class="fas fa-file-alt"></i> <?php echo $user['total_requests']; ?> demandes<br>
                                                    <i class="fas fa-server"></i> <?php echo $user['assigned_vms']; ?> VM assignées
                                                </small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php echo date('d/m/Y', strtotime($user['created_at'])); ?><br>
                                            <small class="text-muted"><?php echo time_ago($user['created_at']); ?></small>
                                        </td>
                                        <td>
                                            <div class="btn-group" role="group">
                                                <button class="btn btn-sm btn-outline-primary" 
                                                        onclick="editUser(<?php echo htmlspecialchars(json_encode($user)); ?>)">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                                    <button class="btn btn-sm btn-outline-danger" 
                                                            onclick="deleteUser(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['username']); ?>')">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal d'ajout d'utilisateur -->
    <div class="modal fade" id="addUserModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="fas fa-plus"></i> Ajouter un utilisateur</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Nom d'utilisateur <span class="text-danger">*</span></label>
                                    <input type="text" name="username" class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Mot de passe <span class="text-danger">*</span></label>
                                    <input type="password" name="password" class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Rôle <span class="text-danger">*</span></label>
                                    <select name="role" class="form-select" required>
                                        <option value="">Sélectionner un rôle</option>
                                        <option value="admin">Administrateur</option>
                                        <option value="professor">Professeur</option>
                                        <option value="student">Étudiant</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Prénom <span class="text-danger">*</span></label>
                                    <input type="text" name="first_name" class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Nom <span class="text-danger">*</span></label>
                                    <input type="text" name="last_name" class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Email <span class="text-danger">*</span></label>
                                    <input type="email" name="email" class="form-control" required>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">ID Externe (API École)</label>
                            <input type="text" name="external_id" class="form-control" 
                                   placeholder="ID de l'utilisateur dans le système externe">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-save"></i> Ajouter
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal d'édition d'utilisateur -->
    <div class="modal fade" id="editUserModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="fas fa-edit"></i> Modifier l'utilisateur</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="user_id" id="edit_user_id">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Nom d'utilisateur <span class="text-danger">*</span></label>
                                    <input type="text" name="username" id="edit_username" class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Nouveau mot de passe</label>
                                    <input type="password" name="new_password" class="form-control" 
                                           placeholder="Laisser vide pour ne pas changer">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Rôle <span class="text-danger">*</span></label>
                                    <select name="role" id="edit_role" class="form-select" required>
                                        <option value="admin">Administrateur</option>
                                        <option value="professor">Professeur</option>
                                        <option value="student">Étudiant</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Prénom <span class="text-danger">*</span></label>
                                    <input type="text" name="first_name" id="edit_first_name" class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Nom <span class="text-danger">*</span></label>
                                    <input type="text" name="last_name" id="edit_last_name" class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Email <span class="text-danger">*</span></label>
                                    <input type="email" name="email" id="edit_email" class="form-control" required>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">ID Externe (API École)</label>
                            <input type="text" name="external_id" id="edit_external_id" class="form-control">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Modifier
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal de suppression -->
    <div class="modal fade" id="deleteUserModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title text-danger"><i class="fas fa-trash"></i> Supprimer l'utilisateur</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="user_id" id="delete_user_id">
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            Êtes-vous sûr de vouloir supprimer l'utilisateur <strong id="delete_username"></strong> ?
                            <br><br>
                            Cette action est irréversible et supprimera également toutes les données associées.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="fas fa-trash"></i> Supprimer
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function editUser(user) {
            document.getElementById('edit_user_id').value = user.id;
            document.getElementById('edit_username').value = user.username;
            document.getElementById('edit_role').value = user.role;
            document.getElementById('edit_first_name').value = user.first_name;
            document.getElementById('edit_last_name').value = user.last_name;
            document.getElementById('edit_email').value = user.email;
            document.getElementById('edit_external_id').value = user.external_id || '';
            
            const modal = new bootstrap.Modal(document.getElementById('editUserModal'));
            modal.show();
        }
        
        function deleteUser(userId, username) {
            document.getElementById('delete_user_id').value = userId;
            document.getElementById('delete_username').textContent = username;
            
            const modal = new bootstrap.Modal(document.getElementById('deleteUserModal'));
            modal.show();
        }
    </script>
</body>
</html>
