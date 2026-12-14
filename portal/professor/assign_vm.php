<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('professor');

$message = '';
$request_id = isset($_GET['request_id']) ? (int)$_GET['request_id'] : null;

// Récupérer les étudiants
$students = [];
$sql = "SELECT id, username, first_name, last_name, email FROM users WHERE role = 'student' ORDER BY last_name, first_name";
if ($result = $mysqli->query($sql)) {
    while ($student = $result->fetch_assoc()) {
        $students[] = $student;
    }
}

// Récupérer les VM non assignées avec leur capacité max
$available_vms = [];
$sql = "SELECT vi.id, vi.name, vi.ip_address, r.max_students_per_vm, r.purpose,
               c.name as course_name, c.code as course_code,
               COUNT(a.id) as current_assignments
        FROM vm_instances vi
        JOIN requests r ON vi.request_id = r.id
        LEFT JOIN courses c ON r.course_id = c.id
        LEFT JOIN assignments a ON vi.id = a.vm_instance_id
        WHERE r.requester_id = ? AND vi.status = 'active' 
        AND r.purpose = 'course'
        GROUP BY vi.id
        HAVING current_assignments < r.max_students_per_vm
        ORDER BY r.id, vi.name";

if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($vm = $result->fetch_assoc()) {
        $available_vms[] = $vm;
    }
    $stmt->close();
}

// Traitement de l'assignation
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $vm_ids = $_POST['vm_ids'] ?? [];
    $student_ids = $_POST['student_ids'] ?? [];
    
    if (empty($vm_ids) || empty($student_ids)) {
        $message = '<div class="alert alert-danger">Veuillez sélectionner au moins une VM et un étudiant.</div>';
    } else {
        $success_count = 0;
        $error_count = 0;
        
        foreach ($vm_ids as $vm_id) {
            $vm_id = (int)$vm_id;
            
            // Récupérer la capacité max de la VM
            $sql = "SELECT r.max_students_per_vm 
                    FROM vm_instances vi
                    JOIN requests r ON vi.request_id = r.id
                    WHERE vi.id = ?";
            
            if ($stmt = $mysqli->prepare($sql)) {
                $stmt->bind_param("i", $vm_id);
                $stmt->execute();
                $result = $stmt->get_result();
                $vm_info = $result->fetch_assoc();
                $stmt->close();
                
                if ($vm_info) {
                    $max_students = $vm_info['max_students_per_vm'];
                    
                    // Vérifier le nombre d'étudiants sélectionnés
                    if (count($student_ids) > $max_students) {
                        $message .= '<div class="alert alert-danger">La VM '.$vm_id.' ne peut accepter que '.$max_students.' étudiants maximum</div>';
                        $error_count++;
                        continue;
                    }
                    
                    foreach ($student_ids as $student_id) {
                        $student_id = (int)$student_id;
                        
                        // Vérifier si l'assignation existe déjà
                        $check_sql = "SELECT id FROM assignments 
                                    WHERE vm_instance_id = ? AND student_id = ?";
                        if ($check_stmt = $mysqli->prepare($check_sql)) {
                            $check_stmt->bind_param("ii", $vm_id, $student_id);
                            $check_stmt->execute();
                            $check_result = $check_stmt->get_result();
                            
                            if ($check_result->num_rows === 0) {
                                // Insérer l'assignation
                                $insert_sql = "INSERT INTO assignments (vm_instance_id, student_id, assigned_by) 
                                             VALUES (?, ?, ?)";
                                if ($insert_stmt = $mysqli->prepare($insert_sql)) {
                                    $insert_stmt->bind_param("iii", $vm_id, $student_id, $_SESSION['user_id']);
                                    if ($insert_stmt->execute()) {
                                        $success_count++;
                                    } else {
                                        $error_count++;
                                    }
                                    $insert_stmt->close();
                                }
                            }
                            $check_stmt->close();
                        }
                    }
                }
            }
        }
        
        if ($success_count > 0) {
            $message = '<div class="alert alert-success">'.$success_count.' assignations réussies !</div>';
        }
        if ($error_count > 0) {
            $message .= '<div class="alert alert-danger">'.$error_count.' erreurs pendant l\'assignation</div>';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assigner des VM - Professeur</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-chalkboard-teacher"></i> Professeur Panel</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="my_vms.php"><i class="fas fa-arrow-left"></i> Retour</a>
                <a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt"></i> Déconnexion</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="row">
            <div class="col-12">
                <h2><i class="fas fa-user-plus"></i> Assigner des VM aux étudiants</h2>
                <?php echo $message; ?>
            </div>
        </div>

        <?php if (empty($available_vms)): ?>
            <div class="alert alert-info text-center">
                <i class="fas fa-info-circle fa-3x mb-3"></i>
                <h4>Aucune VM disponible</h4>
                <p>Toutes vos VM sont déjà assignées ou aucune VM n'est déployée.</p>
            </div>
        <?php else: ?>
            <form method="POST">
                <div class="row">
                    <!-- Colonne VM -->
                    <div class="col-md-6">
                        <div class="card mb-4">
                            <div class="card-header bg-primary text-white">
                                <h5><i class="fas fa-server"></i> Machines Virtuelles</h5>
                            </div>
                            <div class="card-body">
                                <?php foreach ($available_vms as $vm): ?>
                                    <div class="form-check mb-3">
                                        <input class="form-check-input" type="checkbox" 
                                               name="vm_ids[]" 
                                               value="<?= $vm['id'] ?>" 
                                               id="vm_<?= $vm['id'] ?>">
                                        <label class="form-check-label" for="vm_<?= $vm['id'] ?>">
                                            <strong><?= htmlspecialchars($vm['name']) ?></strong><br>
                                            <small class="text-muted">
                                                IP: <?= $vm['ip_address'] ?><br>
                                                Capacité: <?= $vm['max_students_per_vm'] ?> étudiants max
                                            </small>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                                <div class="mt-3">
                                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="toggleCheckboxes('vm_ids', true)">
                                        <i class="fas fa-check-square"></i> Tout sélectionner
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleCheckboxes('vm_ids', false)">
                                        <i class="fas fa-square"></i> Tout désélectionner
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Colonne Étudiants -->
                    <div class="col-md-6">
                        <div class="card mb-4">
                            <div class="card-header bg-success text-white">
                                <h5><i class="fas fa-users"></i> Étudiants</h5>
                            </div>
                            <div class="card-body" style="max-height: 500px; overflow-y: auto;">
                                <?php foreach ($students as $student): ?>
                                    <div class="form-check mb-3">
                                        <input class="form-check-input" type="checkbox" 
                                               name="student_ids[]" 
                                               value="<?= $student['id'] ?>" 
                                               id="student_<?= $student['id'] ?>">
                                        <label class="form-check-label" for="student_<?= $student['id'] ?>">
                                            <?= htmlspecialchars($student['first_name'].' '.$student['last_name']) ?>
                                            <small class="text-muted">(<?= $student['username'] ?>)</small>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                                <div class="mt-3">
                                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="toggleCheckboxes('student_ids', true)">
                                        <i class="fas fa-check-square"></i> Tout sélectionner
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleCheckboxes('student_ids', false)">
                                        <i class="fas fa-square"></i> Tout désélectionner
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="text-center mt-4">
                    <button type="submit" class="btn btn-success btn-lg">
                        <i class="fas fa-save"></i> Enregistrer les assignations
                    </button>
                    <a href="my_vms.php" class="btn btn-secondary btn-lg">
                        <i class="fas fa-times"></i> Annuler
                    </a>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleCheckboxes(name, state) {
            document.querySelectorAll(`input[name="${name}[]"]`).forEach(checkbox => {
                checkbox.checked = state;
            });
        }
    </script>
</body>
</html>
