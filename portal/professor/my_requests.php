<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('professor');

// Récupérer les demandes du professeur
$requests = get_user_requests($_SESSION['user_id'], $mysqli);

// Récupérer les services pour chaque demande
foreach ($requests as &$request) {
    $sql = "SELECT s.name FROM request_services rs 
            JOIN services s ON rs.service_id = s.id 
            WHERE rs.request_id = ?";
    
    $services = [];
    if ($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $request['id']);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($service = $result->fetch_assoc()) {
            $services[] = $service['name'];
        }
        $stmt->close();
    }
    $request['services'] = $services;
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes Demandes - Professeur</title>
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
                <h2><i class="fas fa-file-alt"></i> Mes Demandes de VM</h2>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active">Mes demandes</li>
                    </ol>
                </nav>
            </div>
        </div>

        <div class="row mb-3">
            <div class="col-12">
                <a href="request.php" class="btn btn-success">
                    <i class="fas fa-plus"></i> Nouvelle demande
                </a>
            </div>
        </div>

        <div class="row">
            <div class="col-12">
                <?php if (empty($requests)): ?>
                    <div class="alert alert-info text-center">
                        <i class="fas fa-info-circle fa-3x mb-3"></i>
                        <h4>Aucune demande trouvée</h4>
                        <p>Vous n'avez pas encore fait de demande de machine virtuelle.</p>
                        <a href="request.php" class="btn btn-success">
                            <i class="fas fa-plus"></i> Faire ma première demande
                        </a>
                    </div>
                <?php else: ?>
                    <?php foreach ($requests as $request): ?>
                        <div class="card mb-3">
                            <div class="card-header">
                                <div class="row align-items-center">
                                    <div class="col-md-8">
                                        <h5 class="mb-0">
                                            <i class="fas fa-hashtag"></i> Demande #<?php echo $request['id']; ?>
                                            <span class="badge bg-<?php echo get_status_badge_class($request['status']); ?>">
                                                <i class="<?php echo get_status_icon($request['status']); ?>"></i>
                                                <?php echo ucfirst($request['status']); ?>
                                            </span>
                                        </h5>
                                        <small class="text-muted">
                                            Créée le <?php echo date('d/m/Y H:i', strtotime($request['created_at'])); ?>
                                            <?php if ($request['approved_at']): ?>
                                                - Approuvée le <?php echo date('d/m/Y H:i', strtotime($request['approved_at'])); ?>
                                            <?php endif; ?>
                                        </small>
                                    </div>
                                    <div class="col-md-4 text-end">
                                        <div class="btn-group" role="group">
                                            <a href="view_request.php?id=<?php echo $request['id']; ?>" 
                                               class="btn btn-sm btn-outline-primary">
                                                <i class="fas fa-eye"></i> Voir
                                            </a>
                                            <?php if ($request['status'] == 'deployed'): ?>
                                                <a href="view_vms.php?request_id=<?php echo $request['id']; ?>" 
                                                   class="btn btn-sm btn-success">
                                                    <i class="fas fa-server"></i> VM
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <h6><i class="fas fa-cogs"></i> Configuration</h6>
                                        <p class="mb-1">
                                            <strong>Objectif:</strong> 
                                            <span class="badge bg-<?php echo $request['purpose'] == 'course' ? 'primary' : 'secondary'; ?>">
                                                <?php echo ucfirst($request['purpose']); ?>
                                            </span>
                                        </p>
                                        <?php if ($request['course_name']): ?>
                                            <p class="mb-1">
                                                <strong>Cours:</strong> 
                                                <?php echo htmlspecialchars($request['course_name']); ?>
                                                (<?php echo htmlspecialchars($request['course_code']); ?>)
                                            </p>
                                        <?php endif; ?>
                                        <p class="mb-1">
                                            <strong>Type:</strong> 
                                            <?php echo htmlspecialchars($request['vm_type_name'] ?: 'Configuration personnalisée'); ?>
                                        </p>
                                        <?php if (!$request['vm_type_name']): ?>
                                            <p class="mb-1">
                                                <strong>Ressources:</strong> 
                                                <?php echo $request['custom_cpu']; ?> CPU, 
                                                <?php echo $request['custom_ram']; ?> MB RAM, 
                                                <?php echo $request['custom_disk']; ?> GB disque
                                            </p>
                                        <?php endif; ?>
                                        <p class="mb-1">
                                            <strong>Quantité:</strong> <?php echo $request['quantity']; ?> VM
                                        </p>
                                    </div>
                                    
                                    <div class="col-md-6">
                                        <h6><i class="fas fa-info-circle"></i> Détails</h6>
                                        
                                        <?php if (!empty($request['services'])): ?>
                                            <p class="mb-1">
                                                <strong>Services:</strong><br>
                                                <?php foreach ($request['services'] as $service): ?>
                                                    <span class="badge bg-secondary me-1"><?php echo htmlspecialchars($service); ?></span>
                                                <?php endforeach; ?>
                                            </p>
                                        <?php endif; ?>
                                        
                                        <?php if ($request['notes']): ?>
                                            <p class="mb-2">
                                                <strong>Notes:</strong><br>
                                                <small><?php echo nl2br(htmlspecialchars($request['notes'])); ?></small>
                                            </p>
                                        <?php endif; ?>
                                        
                                        <?php if ($request['admin_comment']): ?>
                                            <div class="alert alert-<?php echo $request['status'] == 'rejected' ? 'danger' : 'info'; ?> alert-sm">
                                                <strong>Commentaire admin:</strong><br>
                                                <small><?php echo nl2br(htmlspecialchars($request['admin_comment'])); ?></small>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <?php if ($request['status'] == 'deployed'): ?>
                                    <div class="row mt-3">
                                        <div class="col-12">
                                            <div class="alert alert-success">
                                                <i class="fas fa-rocket"></i> 
                                                Vos VM sont déployées ! 
                                                <a href="view_vms.php?request_id=<?php echo $request['id']; ?>" class="alert-link">
                                                    Voir et gérer les VM
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
