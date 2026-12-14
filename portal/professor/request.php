<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('professor');

$message = '';
$vm_types = [];
$services = [];
$courses = [];

// Récupérer les types de VM
$sql = "SELECT * FROM vm_types ORDER BY name";
$result = $mysqli->query($sql);
if ($result) {
    while ($vm_type = $result->fetch_assoc()) {
        $vm_types[] = $vm_type;
    }
}

// Récupérer les services disponibles
$sql = "SELECT * FROM services ORDER BY category, name";
$result = $mysqli->query($sql);
if ($result) {
    while ($service = $result->fetch_assoc()) {
        $services[] = $service;
    }
}

// Récupérer les cours du professeur
$sql = "SELECT * FROM courses WHERE professor_id = ? ORDER BY name";
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($course = $result->fetch_assoc()) {
        $courses[] = $course;
    }
    $stmt->close();
}

// Traitement du formulaire de demande
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $vm_type_id = !empty($_POST['vm_type_id']) ? (int)$_POST['vm_type_id'] : null;
    $course_id = !empty($_POST['course_id']) ? (int)$_POST['course_id'] : null;
    $purpose = sanitize_input($_POST['purpose']);
    $quantity = (int)$_POST['quantity'];
    $notes = sanitize_input($_POST['notes'] ?? '');
    $is_group_vm = isset($_POST['is_group_vm']) ? 1 : 0;
    $group_name = sanitize_input($_POST['group_name'] ?? '');
    $max_students_per_vm = (int)($_POST['max_students_per_vm'] ?? 1);
    
    // Configuration personnalisée
    $custom_cpu = !empty($_POST['custom_cpu']) ? (int)$_POST['custom_cpu'] : null;
    $custom_ram = !empty($_POST['custom_ram']) ? (int)$_POST['custom_ram'] : null;
    $custom_disk = !empty($_POST['custom_disk']) ? (int)$_POST['custom_disk'] : null;
    $custom_os = !empty($_POST['custom_os']) ? sanitize_input($_POST['custom_os']) : null;
    $vagrant_box = !empty($_POST['vagrant_box']) ? sanitize_input($_POST['vagrant_box']) : null;
    
    // Services sélectionnés
    $selected_services = $_POST['services'] ?? [];

    // Validation
    $errors = [];
    if ($quantity < 1 || $quantity > 50) {
        $errors[] = "La quantité doit être entre 1 et 50";
    }
    if ($purpose == 'course' && !$course_id) {
        $errors[] = "Veuillez sélectionner un cours pour une demande de cours";
    }
    if ($is_group_vm) {
        if (empty($group_name)) {
            $errors[] = "Le nom du groupe est obligatoire pour les VM de groupe";
        }
        if ($max_students_per_vm < 1 || $max_students_per_vm > 10) {
            $errors[] = "Le nombre d'étudiants par VM doit être entre 1 et 10";
        }
    }

    if (empty($errors)) {
        // Insérer la demande
        $sql = "INSERT INTO requests (requester_id, course_id, vm_type_id, custom_cpu, custom_ram, custom_disk, 
                   custom_os, vagrant_box, quantity, purpose, is_group_vm, group_name, max_students_per_vm, notes) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        if ($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param("iiiiiissssisss", 
                $_SESSION['user_id'], 
                $course_id, 
                $vm_type_id, 
                $custom_cpu, 
                $custom_ram, 
                $custom_disk, 
                $custom_os, 
                $vagrant_box, 
                $quantity, 
                $purpose,
                $is_group_vm,
                $group_name,
                $max_students_per_vm,
                $notes
            );
            
            if ($stmt->execute()) {
                $request_id = $mysqli->insert_id;
                
                // Insérer les services sélectionnés
                if (!empty($selected_services)) {
                    $service_sql = "INSERT INTO request_services (request_id, service_id) VALUES (?, ?)";
                    $service_stmt = $mysqli->prepare($service_sql);
                    
                    foreach ($selected_services as $service_id) {
                        $service_stmt->bind_param("ii", $request_id, $service_id);
                        $service_stmt->execute();
                    }
                    $service_stmt->close();
                }
                
                $message = '<div class="alert alert-success">Demande soumise avec succès! ID: ' . $request_id . '</div>';
            } else {
                $message = '<div class="alert alert-danger">Erreur lors de la soumission de la demande: ' . $stmt->error . '</div>';
            }
            $stmt->close();
        }
    } else {
        $message = '<div class="alert alert-danger">' . implode('<br>', $errors) . '</div>';
    }
}

// Grouper les services par catégorie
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
    <title>Nouvelle Demande - Professeur</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-chalkboard-teacher"></i> Professeur Panel</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt"></i> Déconnexion</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="row">
            <div class="col-12">
                <h2><i class="fas fa-plus-circle"></i> Nouvelle demande de VM</h2>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active">Nouvelle demande</li>
                    </ol>
                </nav>
            </div>
        </div>

        <?php echo $message; ?>

        <form method="POST" class="mt-4">
            <div class="row">
                <!-- Configuration générale -->
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <h5><i class="fas fa-info-circle"></i> Informations générales</h5>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label">Objectif <span class="text-danger">*</span></label>
                                <select name="purpose" id="purpose" class="form-select" required>
                                    <option value="">Sélectionner l'objectif</option>
                                    <option value="course">Pour un cours</option>
                                    <option value="personal">Personnel</option>
                                </select>
                            </div>
                            
                            <div class="mb-3" id="course-selection" style="display: none;">
                                <label class="form-label">Cours</label>
                                <select name="course_id" class="form-select">
                                    <option value="">Sélectionner un cours</option>
                                    <?php foreach ($courses as $course): ?>
                                        <option value="<?php echo $course['id']; ?>">
                                            <?php echo htmlspecialchars($course['name']); ?> 
                                            (<?php echo htmlspecialchars($course['code']); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Quantité <span class="text-danger">*</span></label>
                                <input type="number" name="quantity" class="form-control" value="1" min="1" max="50" required>
                                <small class="form-text text-muted">Nombre de VM identiques à créer</small>
                            </div>

                            <div class="mb-3" id="group-vm-section" style="display: none;">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="is_group_vm" id="is_group_vm" value="1">
                                    <label class="form-check-label" for="is_group_vm">
                                        <strong>VM de groupe</strong> (plusieurs étudiants par VM)
                                    </label>
                                </div>
                            </div>

                            <div class="mb-3" id="group-details" style="display: none;">
                                <label class="form-label">Nom du groupe <span class="text-danger">*</span></label>
                                <input type="text" name="group_name" class="form-control" placeholder="ex: Groupe-LD-S6-2024">
                                <small class="form-text text-muted">Une seule VM sera créée pour ce groupe</small>
                            </div>

                            <div class="mb-3" id="max-students" style="display: none;">
                                <label class="form-label">Nombre max d'étudiants pour ce groupe <span class="text-danger">*</span></label>
                                <select name="max_students_per_vm" class="form-select" required>
                                    <?php for ($i = 2; $i <= 10; $i++): ?>
                                        <option value="<?php echo $i; ?>"><?php echo $i; ?> étudiants</option>
                                    <?php endfor; ?>
                                </select>
                            </div>

                            <div class="mb-3" id="ssh-access" style="display: none;">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="ssh_access_blocked" id="ssh_access_blocked" value="1">
                                    <label class="form-check-label" for="ssh_access_blocked">
                                        Bloquer l'accès SSH pour les étudiants
                                    </label>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Notes / Justification</label>
                                <textarea name="notes" class="form-control" rows="3" placeholder="Décrivez l'utilisation prévue des VM"></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Configuration VM -->
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <h5><i class="fas fa-cogs"></i> Configuration de la VM</h5>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label">Type de VM prédéfini</label>
                                <select name="vm_type_id" id="vm_type_select" class="form-select">
                                    <option value="">Configuration personnalisée</option>
                                    <?php foreach ($vm_types as $type): ?>
                                        <option value="<?php echo $type['id']; ?>" 
                                                data-cpu="<?php echo $type['base_cpu']; ?>"
                                                data-ram="<?php echo $type['base_ram']; ?>"
                                                data-disk="<?php echo $type['base_disk']; ?>"
                                                data-os="<?php echo $type['base_os']; ?>"
                                                data-box="<?php echo $type['vagrant_box']; ?>">
                                            <?php echo htmlspecialchars($type['name']); ?> - <?php echo htmlspecialchars($type['description']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">CPU</label>
                                <input type="number" name="custom_cpu" id="custom_cpu" class="form-control" min="1" max="16">
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">RAM (MB)</label>
                                <input type="number" name="custom_ram" id="custom_ram" class="form-control" min="512" max="16384" step="512">
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Disque (GB)</label>
                                <input type="number" name="custom_disk" id="custom_disk" class="form-control" min="10" max="500" step="10">
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Système d'exploitation</label>
                                <input type="text" name="custom_os" id="custom_os" class="form-control" placeholder="ex: Ubuntu 22.04">
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Vagrant Box</label>
                                <input type="text" name="vagrant_box" id="vagrant_box" class="form-control" placeholder="ex: ubuntu/jammy64">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Services supplémentaires -->
            <div class="row mt-4">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h5><i class="fas fa-puzzle-piece"></i> Services supplémentaires</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <?php foreach ($services_by_category as $category => $category_services): ?>
                                <div class="col-md-6 mb-3">
                                    <h6 class="text-primary">
                                        <i class="fas fa-<?php echo $category == 'web' ? 'globe' : ($category == 'database' ? 'database' : ($category == 'development' ? 'code' : 'cog')); ?>"></i>
                                        <?php echo ucfirst($category); ?>
                                    </h6>
                                    <?php foreach ($category_services as $service): ?>
                                        <div class="form-check">
                                            <input class="form-check-input service-checkbox" type="checkbox" 
                                                   name="services[]" value="<?php echo $service['id']; ?>"
                                                   data-cpu="<?php echo $service['required_cpu']; ?>"
                                                   data-ram="<?php echo $service['required_ram']; ?>"
                                                   data-disk="<?php echo $service['required_disk']; ?>">
                                            <label class="form-check-label">
                                                <strong><?php echo htmlspecialchars($service['name']); ?></strong><br>
                                                <small class="text-muted"><?php echo htmlspecialchars($service['description']); ?></small>
                                                <?php if ($service['required_cpu'] || $service['required_ram'] || $service['required_disk']): ?>
                                                    <br><small class="text-warning">
                                                        Requis: +<?php echo $service['required_cpu']; ?> CPU, 
                                                        +<?php echo $service['required_ram']; ?> MB RAM, 
                                                        +<?php echo $service['required_disk']; ?> GB disque
                                                    </small>
                                                <?php endif; ?>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Résumé des ressources -->
            <div class="row mt-4">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h5><i class="fas fa-calculator"></i> Résumé des ressources</h5>
                        </div>
                        <div class="card-body">
                            <div class="row text-center">
                                <div class="col-md-3">
                                    <div class="stats-card bg-primary text-white">
                                        <h4 id="total-cpu">0</h4>
                                        <p>CPU Total</p>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="stats-card bg-info text-white">
                                        <h4 id="total-ram">0</h4>
                                        <p>RAM Total (MB)</p>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="stats-card bg-warning text-white">
                                        <h4 id="total-disk">0</h4>
                                        <p>Disque Total (GB)</p>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="stats-card bg-success text-white">
                                        <h4 id="total-services">0</h4>
                                        <p>Services</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="row mt-4">
                <div class="col-12 text-center">
                    <button type="submit" class="btn btn-success btn-lg">
                        <i class="fas fa-paper-plane"></i> Soumettre la demande
                    </button>
                    <a href="dashboard.php" class="btn btn-secondary btn-lg ms-2">
                        <i class="fas fa-times"></i> Annuler
                    </a>
                </div>
            </div>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        $(document).ready(function() {
            // Gestion du changement d'objectif
            $('#purpose').change(function() {
                if ($(this).val() === 'course') {
                    $('#course-selection, #group-vm-section').show();
                } else {
                    $('#course-selection, #group-vm-section, #group-details, #max-students').hide();
                    $('#is_group_vm').prop('checked', false);
                }
            });

            // Gestion du changement de type de VM
            $('#vm_type_select').change(function() {
                var selected = $(this).find(':selected');
                if (selected.val()) {
                    $('#custom_cpu').val(selected.data('cpu'));
                    $('#custom_ram').val(selected.data('ram'));
                    $('#custom_disk').val(selected.data('disk'));
                    $('#custom_os').val(selected.data('os'));
                    $('#vagrant_box').val(selected.data('box'));
                }
                updateResourceSummary();
            });
            
            // Gestion des services et mise à jour des ressources
            $('.service-checkbox, #custom_cpu, #custom_ram, #custom_disk').on('change input', updateResourceSummary);

            // Gestion des VM de groupe
            $('#is_group_vm').change(function() {
                if ($(this).is(':checked')) {
                    $('#group-details, #max-students, #ssh-access').show();
                    $('input[name="quantity"]').val(1).prop('readonly', true);
                } else {
                    $('#group-details, #max-students, #ssh-access').hide();
                    $('input[name="quantity"]').prop('readonly', false);
                }
            });

            function updateResourceSummary() {
                let baseCpu = parseInt($('#custom_cpu').val()) || 0;
                let baseRam = parseInt($('#custom_ram').val()) || 0;
                let baseDisk = parseInt($('#custom_disk').val()) || 0;
                let serviceCount = 0;
                
                $('.service-checkbox:checked').each(function() {
                    baseCpu += parseInt($(this).data('cpu')) || 0;
                    baseRam += parseInt($(this).data('ram')) || 0;
                    baseDisk += parseInt($(this).data('disk')) || 0;
                    serviceCount++;
                });
                
                $('#total-cpu').text(baseCpu);
                $('#total-ram').text(baseRam);
                $('#total-disk').text(baseDisk);
                $('#total-services').text(serviceCount);
            }
        });
    </script>
</body>
</html>
