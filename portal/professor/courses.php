<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('professor');

// Récupérer les cours du professeur avec statistiques
$sql = "SELECT c.*, 
               COUNT(DISTINCT r.id) as total_requests,
               COUNT(DISTINCT vi.id) as total_vms,
               COUNT(DISTINCT a.id) as assigned_vms
        FROM courses c 
        LEFT JOIN requests r ON c.id = r.course_id 
        LEFT JOIN vm_instances vi ON r.id = vi.request_id AND vi.status = 'active'
        LEFT JOIN assignments a ON vi.id = a.vm_instance_id
        WHERE c.professor_id = ?
        GROUP BY c.id 
        ORDER BY c.created_at DESC";

$courses = [];
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($course = $result->fetch_assoc()) {
        $courses[] = $course;
    }
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes Cours - Professeur</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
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

    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <h2><i class="fas fa-book"></i> Mes Cours</h2>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active">Mes cours</li>
                    </ol>
                </nav>
            </div>
        </div>

        <div class="row mb-4">
            <div class="col-12">
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i>
                    <strong>Note:</strong> Les cours sont gérés par l'administration. 
                    Contactez un administrateur pour ajouter, modifier ou supprimer des cours.
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-12">
                <?php if (empty($courses)): ?>
                    <div class="alert alert-warning text-center">
                        <i class="fas fa-exclamation-triangle fa-3x mb-3"></i>
                        <h4>Aucun cours assigné</h4>
                        <p>Vous n'avez pas encore de cours assignés. Contactez l'administration pour vous assigner des cours.</p>
                    </div>
                <?php else: ?>
                    <div class="row">
                        <?php foreach ($courses as $course): ?>
                        <div class="col-md-6 col-lg-4 mb-4">
                            <div class="card">
                                <div class="card-header">
                                    <h6 class="mb-0">
                                        <i class="fas fa-book"></i> <?php echo htmlspecialchars($course['name']); ?>
                                    </h6>
                                    <small class="text-muted"><?php echo htmlspecialchars($course['code']); ?></small>
                                </div>
                                <div class="card-body">
                                    <?php if ($course['description']): ?>
                                        <p class="card-text">
                                            <small class="text-muted"><?php echo htmlspecialchars($course['description']); ?></small>
                                        </p>
                                    <?php endif; ?>
                                    
                                    <div class="mb-2">
                                        <strong>Période:</strong><br>
                                        <small>
                                            <i class="fas fa-calendar"></i> <?php echo htmlspecialchars($course['semester']); ?> - 
                                            <?php echo htmlspecialchars($course['year']); ?>
                                        </small>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <strong>Statistiques VM:</strong><br>
                                        <small class="text-info">
                                            <i class="fas fa-file-alt"></i> <?php echo $course['total_requests']; ?> demandes<br>
                                            <i class="fas fa-server"></i> <?php echo $course['total_vms']; ?> VM actives<br>
                                            <i class="fas fa-user-check"></i> <?php echo $course['assigned_vms']; ?> VM assignées
                                        </small>
                                    </div>
                                    
                                    <div class="btn-group w-100" role="group">
                                        <a href="request.php" class="btn btn-sm btn-primary">
                                            <i class="fas fa-plus"></i> Demander VM
                                        </a>
                                        <?php if ($course['total_vms'] > 0): ?>
                                            <a href="my_vms.php" class="btn btn-sm btn-success">
                                                <i class="fas fa-server"></i> Voir VM
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="card-footer">
                                    <small class="text-muted">
                                        Créé le <?php echo date('d/m/Y', strtotime($course['created_at'])); ?>
                                    </small>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
