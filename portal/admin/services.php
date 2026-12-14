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
            $category = sanitize_input($_POST['category']);
            $required_cpu = (int)$_POST['required_cpu'];
            $required_ram = (int)$_POST['required_ram'];
            $required_disk = (int)$_POST['required_disk'];
            $provision_script = sanitize_input($_POST['provision_script']);
            
            $sql = "INSERT INTO services (name, description, category, required_cpu, required_ram, required_disk, provision_script) VALUES (?, ?, ?, ?, ?, ?, ?)";
            if ($stmt = $mysqli->prepare($sql)) {
                $stmt->bind_param("sssiiss", $name, $description, $category, $required_cpu, $required_ram, $required_disk, $provision_script);
                if ($stmt->execute()) {
                    $message = '<div class="alert alert-success">Service ajouté avec succès!</div>';
                } else {
                    $message = '<div class="alert alert-danger">Erreur lors de l\'ajout: ' . $stmt->error . '</div>';
                }
                $stmt->close();
            }
        } elseif ($action == 'edit') {
            $service_id = (int)$_POST['service_id'];
            $name = sanitize_input($_POST['name']);
            $description = sanitize_input($_POST['description']);
            $category = sanitize_input($_POST['category']);
            $required_cpu = (int)$_POST['required_cpu'];
            $required_ram = (int)$_POST['required_ram'];
            $required_disk = (int)$_POST['required_disk'];
            $provision_script = sanitize_input($_POST['provision_script']);
            
            $sql = "UPDATE services SET name = ?, description = ?, category = ?, required_cpu = ?, required_ram = ?, required_disk = ?, provision_script = ? WHERE id = ?";
            if ($stmt = $mysqli->prepare($sql)) {
                $stmt->bind_param("sssiissi", $name, $description, $category, $required_cpu, $required_ram, $required_disk, $provision_script, $service_id);
                if ($stmt->execute()) {
                    $message = '<div class="alert alert-success">Service modifié avec succès!</div>';
                } else {
                    $message = '<div class="alert alert-danger">Erreur lors de la modification.</div>';
                }
                $stmt->close();
            }
        } elseif ($action == 'delete') {
            $service_id = (int)$_POST['service_id'];
            
            // Vérifier s'il y a des demandes utilisant ce service
            $check_sql = "SELECT COUNT(*) as count FROM request_services WHERE service_id = ?";
            if ($check_stmt = $mysqli->prepare($check_sql)) {
                $check_stmt->bind_param("i", $service_id);
                $check_stmt->execute();
                $result = $check_stmt->get_result();
                $count = $result->fetch_assoc()['count'];
                $check_stmt->close();
                
                if ($count > 0) {
                    $message = '<div class="alert alert-warning">Impossible de supprimer ce service : il est utilisé dans ' . $count . ' demande(s).</div>';
                } else {
                    $sql = "DELETE FROM services WHERE id = ?";
                    if ($stmt = $mysqli->prepare($sql)) {
                        $stmt->bind_param("i", $service_id);
                        if ($stmt->execute()) {
                            $message = '<div class="alert alert-success">Service supprimé avec succès!</div>';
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

// Récupérer tous les services avec statistiques
$sql = "SELECT s.*, 
               COUNT(DISTINCT rs.request_id) as total_requests
        FROM services s 
        LEFT JOIN request_services rs ON s.id = rs.service_id 
        GROUP BY s.id 
        ORDER BY s.category, s.name";

$services = [];
if ($result = $mysqli->query($sql)) {
    while ($service = $result->fetch_assoc()) {
        $services[] = $service;
    }
}

// Grouper par catégorie
$services_by_category = [];
foreach ($services as $service) {
    $category = $service['category'];
    if (!isset($services_by_category[$category])) {
        $services_by_category[$category] = [];
    }
    $services_by_category[$category][] = $service;
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Services - Admin</title>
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
                <h2><i class="fas fa-puzzle-piece"></i> Gestion des Services</h2>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active">Services</li>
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
                        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addServiceModal">
                            <i class="fas fa-plus"></i> Ajouter un service
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Services par catégorie -->
        <?php foreach ($services_by_category as $category => $category_services): ?>
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5>
                            <i class="fas fa-<?php 
                                echo $category == 'web' ? 'globe' : 
                                    ($category == 'database' ? 'database' : 
                                    ($category == 'development' ? 'code' : 'cog')); 
                            ?>"></i> 
                            <?php echo ucfirst($category); ?> (<?php echo count($category_services); ?>)
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <?php foreach ($category_services as $service): ?>
                            <div class="col-md-6 col-lg-4 mb-3">
                                <div class="card vm-card">
                                    <div class="card-header">
                                        <h6 class="mb-0">
                                            <i class="fas fa-puzzle-piece"></i> <?php echo htmlspecialchars($service['name']); ?>
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <p class="card-text">
                                            <small class="text-muted"><?php echo htmlspecialchars($service['description']); ?></small>
                                        </p>
                                        
                                        <div class="mb-2">
                                            <strong>Ressources requises:</strong><br>
                                            <small>
                                                <i class="fas fa-microchip"></i> +<?php echo $service['required_cpu']; ?> CPU<br>
                                                <i class="fas fa-memory"></i> +<?php echo $service['required_ram']; ?> MB RAM<br>
                                                <i class="fas fa-hdd"></i> +<?php echo $service['required_disk']; ?> GB Disque
                                            </small>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <small class="text-info">
                                                <i class="fas fa-chart-bar"></i> 
                                                Utilisé dans <?php echo $service['total_requests']; ?> demande(s)
                                            </small>
                                        </div>
                                        
                                        <div class="btn-group w-100" role="group">
                                            <button class="btn btn-sm btn-outline-primary" 
                                                    onclick="editService(<?php echo htmlspecialchars(json_encode($service)); ?>)">
                                                <i class="fas fa-edit"></i> Modifier
                                            </button>
                                            <button class="btn btn-sm btn-outline-danger" 
                                                    onclick="deleteService(<?php echo $service['id']; ?>, '<?php echo htmlspecialchars($service['name']); ?>')">
                                                <i class="fas fa-trash"></i> Supprimer
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>

        <?php if (empty($services)): ?>
        <div class="row">
            <div class="col-12">
                <div class="alert alert-info text-center">
                    <i class="fas fa-info-circle fa-3x mb-3"></i>
                    <h4>Aucun service trouvé</h4>
                    <p>Commencez par ajouter des services pour les VM.</p>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Modal d'ajout de service -->
    <div class="modal fade" id="addServiceModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="fas fa-plus"></i> Ajouter un service</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Nom du service <span class="text-danger">*</span></label>
                                    <input type="text" name="name" class="form-control" placeholder="ex: Docker" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Description</label>
                                    <textarea name="description" class="form-control" rows="2" 
                                              placeholder="Description du service"></textarea>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Catégorie <span class="text-danger">*</span></label>
                                    <select name="category" class="form-select" required>
                                        <option value="">Sélectionner une catégorie</option>
                                        <option value="web">Web</option>
                                        <option value="database">Base de données</option>
                                        <option value="development">Développement</option>
                                        <option value="system">Système</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">CPU supplémentaire</label>
                                    <input type="number" name="required_cpu" class="form-control" min="0" max="8" value="0">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">RAM supplémentaire (MB)</label>
                                    <input type="number" name="required_ram" class="form-control" min="0" max="4096" 
                                           step="128" value="0">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Disque supplémentaire (GB)</label>
                                    <input type="number" name="required_disk" class="form-control" min="0" max="100" 
                                           step="5" value="0">
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Script de provisioning</label>
                            <textarea name="provision_script" class="form-control" rows="4" 
                                      placeholder="Script bash pour installer ce service (optionnel)"></textarea>
                            <small class="form-text text-muted">Ce script sera utilisé par votre backend pour installer le service</small>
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

    <!-- Modal d'édition de service -->
    <div class="modal fade" id="editServiceModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="fas fa-edit"></i> Modifier le service</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="service_id" id="edit_service_id">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Nom du service <span class="text-danger">*</span></label>
                                    <input type="text" name="name" id="edit_name" class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Description</label>
                                    <textarea name="description" id="edit_description" class="form-control" rows="2"></textarea>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Catégorie <span class="text-danger">*</span></label>
                                    <select name="category" id="edit_category" class="form-select" required>
                                        <option value="web">Web</option>
                                        <option value="database">Base de données</option>
                                        <option value="development">Développement</option>
                                        <option value="system">Système</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">CPU supplémentaire</label>
                                    <input type="number" name="required_cpu" id="edit_required_cpu" class="form-control" 
                                           min="0" max="8">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">RAM supplémentaire (MB)</label>
                                    <input type="number" name="required_ram" id="edit_required_ram" class="form-control" 
                                           min="0" max="4096" step="128">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Disque supplémentaire (GB)</label>
                                    <input type="number" name="required_disk" id="edit_required_disk" class="form-control" 
                                           min="0" max="100" step="5">
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Script de provisioning</label>
                            <textarea name="provision_script" id="edit_provision_script" class="form-control" rows="4"></textarea>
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
    <div class="modal fade" id="deleteServiceModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title text-danger"><i class="fas fa-trash"></i> Supprimer le service</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="service_id" id="delete_service_id">
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            Êtes-vous sûr de vouloir supprimer le service <strong id="delete_service_name"></strong> ?
                            <br><br>
                            Cette action supprimera le service mais pas les demandes existantes qui l'utilisent.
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
        function editService(service) {
            document.getElementById('edit_service_id').value = service.id;
            document.getElementById('edit_name').value = service.name;
            document.getElementById('edit_description').value = service.description || '';
            document.getElementById('edit_category').value = service.category;
            document.getElementById('edit_required_cpu').value = service.required_cpu;
            document.getElementById('edit_required_ram').value = service.required_ram;
            document.getElementById('edit_required_disk').value = service.required_disk;
            document.getElementById('edit_provision_script').value = service.provision_script || '';
            
            const modal = new bootstrap.Modal(document.getElementById('editServiceModal'));
            modal.show();
        }
        
        function deleteService(serviceId, serviceName) {
            document.getElementById('delete_service_id').value = serviceId;
            document.getElementById('delete_service_name').textContent = serviceName;
            
            const modal = new bootstrap.Modal(document.getElementById('deleteServiceModal'));
            modal.show();
        }
    </script>
</body>
</html>
