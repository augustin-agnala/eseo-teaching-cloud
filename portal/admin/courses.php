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
            $code = sanitize_input($_POST['code']);
            $description = sanitize_input($_POST['description']);
            $professor_id = (int)$_POST['professor_id'];
            $semester = sanitize_input($_POST['semester']);
            $year = sanitize_input($_POST['year']);
            
            $sql = "INSERT INTO courses (name, code, description, professor_id, semester, year) VALUES (?, ?, ?, ?, ?, ?)";
            if ($stmt = $mysqli->prepare($sql)) {
                $stmt->bind_param("sssiss", $name, $code, $description, $professor_id, $semester, $year);
                if ($stmt->execute()) {
                    $message = '<div class="alert alert-success">Cours ajouté avec succès!</div>';
                } else {
                    $message = '<div class="alert alert-danger">Erreur lors de l\'ajout: ' . $stmt->error . '</div>';
                }
                $stmt->close();
            }
        } elseif ($action == 'edit') {
            $course_id = (int)$_POST['course_id'];
            $name = sanitize_input($_POST['name']);
            $code = sanitize_input($_POST['code']);
            $description = sanitize_input($_POST['description']);
            $professor_id = (int)$_POST['professor_id'];
            $semester = sanitize_input($_POST['semester']);
            $year = sanitize_input($_POST['year']);
            
            $sql = "UPDATE courses SET name = ?, code = ?, description = ?, professor_id = ?, semester = ?, year = ? WHERE id = ?";
            if ($stmt = $mysqli->prepare($sql)) {
                $stmt->bind_param("sssissi", $name, $code, $description, $professor_id, $semester, $year, $course_id);
                if ($stmt->execute()) {
                    $message = '<div class="alert alert-success">Cours modifié avec succès!</div>';
                } else {
                    $message = '<div class="alert alert-danger">Erreur lors de la modification.</div>';
                }
                $stmt->close();
            }
        } elseif ($action == 'delete') {
            $course_id = (int)$_POST['course_id'];
            
            $sql = "DELETE FROM courses WHERE id = ?";
            if ($stmt = $mysqli->prepare($sql)) {
                $stmt->bind_param("i", $course_id);
                if ($stmt->execute()) {
                    $message = '<div class="alert alert-success">Cours supprimé avec succès!</div>';
                } else {
                    $message = '<div class="alert alert-danger">Erreur lors de la suppression.</div>';
                }
                $stmt->close();
            }
        }
    }
}

// Récupérer tous les cours avec statistiques
$sql = "SELECT c.*, 
               u.first_name, u.last_name, u.username,
               COUNT(DISTINCT r.id) as total_requests,
               COUNT(DISTINCT vi.id) as total_vms
        FROM courses c 
        JOIN users u ON c.professor_id = u.id 
        LEFT JOIN requests r ON c.id = r.course_id 
        LEFT JOIN vm_instances vi ON r.id = vi.request_id AND vi.status = 'active'
        GROUP BY c.id 
        ORDER BY c.created_at DESC";

$courses = [];
if ($result = $mysqli->query($sql)) {
    while ($course = $result->fetch_assoc()) {
        $courses[] = $course;
    }
}

// Récupérer tous les professeurs
$professors = [];
$sql = "SELECT id, username, first_name, last_name FROM users WHERE role = 'professor' ORDER BY last_name, first_name";
if ($result = $mysqli->query($sql)) {
    while ($professor = $result->fetch_assoc()) {
        $professors[] = $professor;
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Cours - Admin</title>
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
                <h2><i class="fas fa-book"></i> Gestion des Cours</h2>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active">Cours</li>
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
                        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addCourseModal">
                            <i class="fas fa-plus"></i> Ajouter un cours
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Liste des cours -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-list"></i> Liste des cours (<?php echo count($courses); ?>)</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($courses)): ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i> Aucun cours trouvé.
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Code</th>
                                            <th>Nom du cours</th>
                                            <th>Professeur</th>
                                            <th>Période</th>
                                            <th>Statistiques</th>
                                            <th>Créé le</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($courses as $course): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($course['code']); ?></strong>
                                            </td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($course['name']); ?></strong>
                                                <?php if ($course['description']): ?>
                                                    <br><small class="text-muted"><?php echo htmlspecialchars($course['description']); ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-primary">
                                                    <i class="fas fa-chalkboard-teacher"></i> Professeur
                                                </span><br>
                                                <strong><?php echo htmlspecialchars($course['first_name'] . ' ' . $course['last_name']); ?></strong><br>
                                                <small class="text-muted">@<?php echo htmlspecialchars($course['username']); ?></small>
                                            </td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($course['semester']); ?></strong><br>
                                                <small class="text-muted"><?php echo htmlspecialchars($course['year']); ?></small>
                                            </td>
                                            <td>
                                                <small>
                                                    <i class="fas fa-file-alt"></i> <?php echo $course['total_requests']; ?> demandes<br>
                                                    <i class="fas fa-server"></i> <?php echo $course['total_vms']; ?> VM actives
                                                </small>
                                            </td>
                                            <td>
                                                <?php echo date('d/m/Y', strtotime($course['created_at'])); ?><br>
                                                <small class="text-muted"><?php echo time_ago($course['created_at']); ?></small>
                                            </td>
                                            <td>
                                                <div class="btn-group" role="group">
                                                    <button class="btn btn-sm btn-outline-primary" 
                                                            onclick="editCourse(<?php echo htmlspecialchars(json_encode($course)); ?>)">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <button class="btn btn-sm btn-outline-danger" 
                                                            onclick="deleteCourse(<?php echo $course['id']; ?>, '<?php echo htmlspecialchars($course['name']); ?>')">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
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

    <!-- Modal d'ajout de cours -->
    <div class="modal fade" id="addCourseModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="fas fa-plus"></i> Ajouter un cours</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Code du cours <span class="text-danger">*</span></label>
                                    <input type="text" name="code" class="form-control" placeholder="ex: INFO301" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Nom du cours <span class="text-danger">*</span></label>
                                    <input type="text" name="name" class="form-control" placeholder="ex: Programmation Web" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Professeur <span class="text-danger">*</span></label>
                                    <select name="professor_id" class="form-select" required>
                                        <option value="">Sélectionner un professeur</option>
                                        <?php foreach ($professors as $professor): ?>
                                            <option value="<?php echo $professor['id']; ?>">
                                                <?php echo htmlspecialchars($professor['first_name'] . ' ' . $professor['last_name']); ?>
                                                (<?php echo htmlspecialchars($professor['username']); ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Semestre <span class="text-danger">*</span></label>
                                    <select name="semester" class="form-select" required>
                                        <option value="">Sélectionner un semestre</option>
                                        <option value="S1">Semestre 1</option>
                                        <option value="S2">Semestre 2</option>
                                        <option value="S3">Semestre 3</option>
                                        <option value="S4">Semestre 4</option>
                                        <option value="S5">Semestre 5</option>
                                        <option value="S6">Semestre 6</option>
                                        <option value="S7">Semestre 7</option>
                                        <option value="S8">Semestre 8</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Année académique <span class="text-danger">*</span></label>
                                    <input type="text" name="year" class="form-control" placeholder="ex: 2024-2025" required>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="3" 
                                      placeholder="Description du cours (optionnel)"></textarea>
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

    <!-- Modal d'édition de cours -->
    <div class="modal fade" id="editCourseModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="fas fa-edit"></i> Modifier le cours</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="course_id" id="edit_course_id">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Code du cours <span class="text-danger">*</span></label>
                                    <input type="text" name="code" id="edit_code" class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Nom du cours <span class="text-danger">*</span></label>
                                    <input type="text" name="name" id="edit_name" class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Professeur <span class="text-danger">*</span></label>
                                    <select name="professor_id" id="edit_professor_id" class="form-select" required>
                                        <?php foreach ($professors as $professor): ?>
                                            <option value="<?php echo $professor['id']; ?>">
                                                <?php echo htmlspecialchars($professor['first_name'] . ' ' . $professor['last_name']); ?>
                                                (<?php echo htmlspecialchars($professor['username']); ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Semestre <span class="text-danger">*</span></label>
                                    <select name="semester" id="edit_semester" class="form-select" required>
                                        <option value="S1">Semestre 1</option>
                                        <option value="S2">Semestre 2</option>
                                        <option value="S3">Semestre 3</option>
                                        <option value="S4">Semestre 4</option>
                                        <option value="S5">Semestre 5</option>
                                        <option value="S6">Semestre 6</option>
                                        <option value="S7">Semestre 7</option>
                                        <option value="S8">Semestre 8</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Année académique <span class="text-danger">*</span></label>
                                    <input type="text" name="year" id="edit_year" class="form-control" required>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" id="edit_description" class="form-control" rows="3"></textarea>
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
    <div class="modal fade" id="deleteCourseModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title text-danger"><i class="fas fa-trash"></i> Supprimer le cours</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="course_id" id="delete_course_id">
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            Êtes-vous sûr de vouloir supprimer le cours <strong id="delete_course_name"></strong> ?
                            <br><br>
                            Cette action supprimera également toutes les demandes associées à ce cours.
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
        function editCourse(course) {
            document.getElementById('edit_course_id').value = course.id;
            document.getElementById('edit_code').value = course.code;
            document.getElementById('edit_name').value = course.name;
            document.getElementById('edit_professor_id').value = course.professor_id;
            document.getElementById('edit_semester').value = course.semester;
            document.getElementById('edit_year').value = course.year;
            document.getElementById('edit_description').value = course.description || '';
            
            const modal = new bootstrap.Modal(document.getElementById('editCourseModal'));
            modal.show();
        }
        
        function deleteCourse(courseId, courseName) {
            document.getElementById('delete_course_id').value = courseId;
            document.getElementById('delete_course_name').textContent = courseName;
            
            const modal = new bootstrap.Modal(document.getElementById('deleteCourseModal'));
            modal.show();
        }
    </script>
</body>
</html>
