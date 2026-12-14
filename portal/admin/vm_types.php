<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('admin');

$message = '';

// Traitement des actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        $action = $_POST['action'];
        
        if ($action == 'add') {
            $name = sanitize_input($_POST['name']);
            $description = sanitize_input($_POST['description']);
            $base_cpu = (int)$_POST['base_cpu'];
            $base_ram = (int)$_POST['base_ram'];
            $base_disk = (int)$_POST['base_disk'];
            $base_os = sanitize_input($_POST['base_os']);
            $vagrant_box = sanitize_input($_POST['vagrant_box']);
            
            $sql = "INSERT INTO vm_types (name, description, base_cpu, base_ram, base_disk, base_os, vagrant_box) VALUES (?, ?, ?, ?, ?, ?, ?)";
            if ($stmt = $mysqli->prepare($sql)) {
                $stmt->bind_param("ssiisss", $name, $description, $base_cpu, $base_ram, $base_disk, $base_os, $vagrant_box);
                if ($stmt->execute()) {
                    $message = '<div class="alert alert-success">Type de VM ajouté avec succès!</div>';
                } else {
                    $message = '<div class="alert alert-danger">Erreur lors de l\'ajout: ' . $stmt->error . '</div>';
                }
                $stmt->close();
            }
        } elseif ($action == 'edit') {
            $type_id = (int)$_POST['type_id'];
            $name = sanitize_input($_POST['name']);
            $description = sanitize_input($_POST['description']);
            $base_cpu = (int)$_POST['base_cpu'];
            $base_ram = (int)$_POST['base_ram'];
            $base_disk = (int)$_POST['base_disk'];
            $base_os = sanitize_input($_POST['base_os']);
            $vagrant_box = sanitize_input($_POST['vagrant_box']);
            
            $sql = "UPDATE vm_types SET name = ?, description = ?, base_cpu = ?, base_ram = ?, base_disk = ?, base_os = ?, vagrant_box = ? WHERE id = ?";
            if ($stmt = $mysqli->prepare($sql)) {
                $stmt->bind_param("ssiisssi", $name, $description, $base_cpu, $base_ram, $base_disk, $base_os, $vagrant_box, $type_id);
                if ($stmt->execute()) {
                    $message = '<div class="alert alert-success">Type de VM modifié avec succès!</div>';
                } else {
                    $message = '<div class="alert alert-danger">Erreur lors de la modification.</div>';
                }
                $stmt->close();
            }
        } elseif ($action == 'delete') {
            $type_id = (int)$_POST['type_id'];
            
            // Vérifier s'il y a des demandes utilisant ce type
            $check_sql = "SELECT COUNT(*) as count FROM requests WHERE vm_type_id = ?";
            if ($check_stmt = $mysqli->prepare($check_sql)) {
                $check_stmt->bind_param("i", $type_id);
                $check_stmt->execute();
                $result = $check_stmt->get_result();
                $count = $result->fetch_assoc()['count'];
                $check_stmt->close();
                
                if ($count > 0) {
                    $message = '<div class="alert alert-warning">Impossible de supprimer ce type : il est utilisé dans ' . $count . ' demande(s).</div>';
                } else {
                    $sql = "DELETE FROM vm_types WHERE id = ?";
                    if ($stmt = $mysqli->prepare($sql)) {
                        $stmt->bind_param("i", $type_id);
                        if ($stmt->execute()) {
                            $message = '<div class="alert alert-success">Type de VM supprimé avec succès!</div>';
                        } else {
                            $message = '<div class="alert alert-danger">Erreur lors de la suppression.</div>';
                        }
                        $stmt->close();
                    }
                }
            }
        }
    }
}

// Récupérer tous les types de VM avec statistiques
$sql = "SELECT vt.*, 
               COUNT(DISTINCT r.id) as total_requests,
               COUNT(DISTINCT vi.id) as total_vms
        FROM vm_types vt 
        LEFT JOIN requests r ON vt.id = r.vm_type_id 
        LEFT JOIN vm_instances vi ON r.id = vi.request_id AND vi.status = 'active'
        GROUP BY vt.id 
        ORDER BY vt.name";

$vm_types = [];
if ($result = $mysqli->query($sql)) {
    while ($type = $result->fetch_assoc()) {
        $vm_types[] = $type;
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Types de VM - Admin</title>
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
                <h2><i class="fas fa-cogs"></i> Gestion des Types de VM</h2>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active">Types de VM</li>
                    </ol>
                </nav>
            </div>
        </div>

        <?php echo $message; ?>

        <!-- Actions -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addTypeModal">
                            <i class="fas fa-plus"></i> Ajouter un type de VM
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Liste des types de VM -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-list"></i> Types de VM disponibles (<?php echo count($vm_types); ?>)</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($vm_types)): ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i> Aucun type de VM trouvé.
                            </div>
                        <?php else: ?>
                            <div class="row">
                                <?php foreach ($vm_types as $type): ?>
                                <div class="col-md-6 col-lg-4 mb-4">
                                    <div class="card vm-card">
                                        <div class="card-header">
                                            <h6 class="mb-0">
                                                <i class="fas fa-server"></i> <?php echo htmlspecialchars($type['name']); ?>
                                            </h6>
                                        </div>
                                        <div class="card-body">
                                            <p class="card-text">
                                                <small class="text-muted"><?php echo htmlspecialchars($type['description']); ?></small>
                                            </p>
                                            
                                            <div class="mb-2">
                                                <strong>Configuration:</strong><br>
                                                <small>
                                                    <i class="fas fa-microchip"></i> <?php echo $type['base_cpu']; ?> CPU<br>
                                                    <i class="fas fa-memory"></i> <?php echo $type['base_ram']; ?> MB RAM<br>
                                                    <i class="fas fa-hdd"></i> <?php echo $type['base_disk']; ?> GB Disque<br>
                                                    <i class="fas fa-desktop"></i> <?php echo htmlspecialchars($type['base_os']); ?>
                                                </small>
                                            </div>
                                            
                                            <div class="mb-2">
                                                <strong>Vagrant Box:</strong><br>
                                                <code><?php echo htmlspecialchars($type['vagrant_box']); ?></code>
                                            </div>
                                            
                                            <div class="mb-3">
                                                <small class="text-info">
                                                    <i class="fas fa-chart-bar"></i> 
                                                    <?php echo $type['total_requests']; ?> demandes | 
                                                    <?php echo $type['total_vms']; ?> VM actives
                                                </small>
                                            </div>
                                            
                                            <div class="btn-group w-100" role="group">
                                                <button class="btn btn-sm btn-outline-primary" 
                                                        onclick="editType(<?php echo htmlspecialchars(json_encode($type)); ?>)">
                                                    <i class="fas fa-edit"></i> Modifier
                                                </button>
                                                <button class="btn btn-sm btn-outline-danger" 
                                                        onclick="deleteType(<?php echo $type['id']; ?>, '<?php echo htmlspecialchars($type['name']); ?>')">
                                                    <i class="fas fa-trash"></i> Supprimer
                                                </button>
                                            </div>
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

    <!-- Modal d'ajout de type -->
    <div class="modal fade" id="addTypeModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="fas fa-plus"></i> Ajouter un type de VM</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Nom du type <span class="text-danger">*</span></label>
                                    <input type="text" name="name" class="form-control" placeholder="ex: E3e-S6" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Description</label>
                                    <textarea name="description" class="form-control" rows="2" 
                                              placeholder="Description du type de VM"></textarea>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Système d'exploitation <span class="text-danger">*</span></label>
                                    <input type="text" name="base_os" class="form-control" placeholder="ex: Ubuntu 22.04" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Vagrant Box <span class="text-danger">*</span></label>
                                    <input type="text" name="vagrant_box" class="form-control" 
                                           placeholder="ex: ubuntu/jammy64" value="ubuntu/jammy64" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">CPU <span class="text-danger">*</span></label>
                                    <input type="number" name="base_cpu" class="form-control" min="1" max="16" value="2" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">RAM (MB) <span class="text-danger">*</span></label>
                                    <input type="number" name="base_ram" class="form-control" min="512" max="16384" 
                                           step="512" value="1024" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Disque (GB) <span class="text-danger">*</span></label>
                                    <input type="number" name="base_disk" class="form-control" min="10" max="500" 
                                           step="10" value="20" required>
                                </div>
                            </div>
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

    <!-- Modal d'édition de type -->
    <div class="modal fade" id="editTypeModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="fas fa-edit"></i> Modifier le type de VM</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="type_id" id="edit_type_id">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Nom du type <span class="text-danger">*</span></label>
                                    <input type="text" name="name" id="edit_name" class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Description</label>
                                    <textarea name="description" id="edit_description" class="form-control" rows="2"></textarea>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Système d'exploitation <span class="text-danger">*</span></label>
                                    <input type="text" name="base_os" id="edit_base_os" class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Vagrant Box <span class="text-danger">*</span></label>
                                    <input type="text" name="vagrant_box" id="edit_vagrant_box" class="form-control" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">CPU <span class="text-danger">*</span></label>
                                    <input type="number" name="base_cpu" id="edit_base_cpu" class="form-control" 
                                           min="1" max="16" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">RAM (MB) <span class="text-danger">*</span></label>
                                    <input type="number" name="base_ram" id="edit_base_ram" class="form-control" 
                                           min="512" max="16384" step="512" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Disque (GB) <span class="text-danger">*</span></label>
                                    <input type="number" name="base_disk" id="edit_base_disk" class="form-control" 
                                           min="10" max="500" step="10" required>
                                </div>
                            </div>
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
    <div class="modal fade" id="deleteTypeModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title text-danger"><i class="fas fa-trash"></i> Supprimer le type de VM</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="type_id" id="delete_type_id">
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            Êtes-vous sûr de vouloir supprimer le type <strong id="delete_type_name"></strong> ?
                            <br><br>
                            Cette action supprimera le type de VM mais pas les demandes existantes qui l'utilisent.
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
        function editType(type) {
            document.getElementById('edit_type_id').value = type.id;
            document.getElementById('edit_name').value = type.name;
            document.getElementById('edit_description').value = type.description || '';
            document.getElementById('edit_base_os').value = type.base_os;
            document.getElementById('edit_vagrant_box').value = type.vagrant_box;
            document.getElementById('edit_base_cpu').value = type.base_cpu;
            document.getElementById('edit_base_ram').value = type.base_ram;
            document.getElementById('edit_base_disk').value = type.base_disk;
            
            const modal = new bootstrap.Modal(document.getElementById('editTypeModal'));
            modal.show();
        }
        
        function deleteType(typeId, typeName) {
            document.getElementById('delete_type_id').value = typeId;
            document.getElementById('delete_type_name').textContent = typeName;
            
            const modal = new bootstrap.Modal(document.getElementById('deleteTypeModal'));
            modal.show();
        }
    </script>
</body>
</html>
