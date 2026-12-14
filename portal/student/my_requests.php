<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('student');

// Récupérer les demandes personnelles
$requests = [];
$sql = "SELECT r.*, c.name as course_name, c.code as course_code 
        FROM requests r 
        LEFT JOIN courses c ON r.course_id = c.id
        WHERE r.requester_id = ? AND r.purpose = 'personal'
        ORDER BY r.created_at DESC";

if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("i", $_SESSION['user_id']);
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
    <title>Mes Demandes - Étudiant</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-success">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-user-graduate"></i> Étudiant</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt"></i> Déconnexion</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <h2><i class="fas fa-file-alt"></i> Mes Demandes Personnelles</h2>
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
                        <p>Vous n'avez pas encore fait de demande de machine virtuelle personnelle.</p>
                        <a href="request.php" class="btn btn-success">
                            <i class="fas fa-plus"></i> Créer une demande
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
                                        </small>
                                    </div>
                                    <div class="col-md-4 text-end">
                                        <div class="btn-group" role="group">
                                            <a href="vm_details.php?request_id=<?php echo $request['id']; ?>" 
                                               class="btn btn-sm btn-outline-primary">
                                                <i class="fas fa-eye"></i> Voir
                                            </a>
                                            <?php if ($request['status'] == 'pending'): ?>
                                                <button class="btn btn-sm btn-danger" 
                                                        onclick="cancelRequest(<?php echo $request['id']; ?>)">
                                                    <i class="fas fa-times"></i> Annuler
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <h6><i class="fas fa-cogs"></i> Configuration demandée</h6>
                                        <?php if ($request['vm_type_id']): ?>
                                            <p><strong>Type prédéfini:</strong> <?php echo htmlspecialchars($request['vm_type_name']); ?></p>
                                        <?php else: ?>
                                            <ul class="list-unstyled">
                                                <li><strong>CPU:</strong> <?php echo $request['custom_cpu']; ?></li>
                                                <li><strong>RAM:</strong> <?php echo $request['custom_ram']; ?> MB</li>
                                                <li><strong>Disque:</strong> <?php echo $request['custom_disk']; ?> GB</li>
                                                <?php if ($request['custom_os']): ?>
                                                    <li><strong>OS:</strong> <?php echo htmlspecialchars($request['custom_os']); ?></li>
                                                <?php endif; ?>
                                            </ul>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-md-6">
                                        <h6><i class="fas fa-comment"></i> Notes</h6>
                                        <p class="text-muted"><?php echo nl2br(htmlspecialchars($request['notes'])); ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function cancelRequest(requestId) {
            if (confirm('Êtes-vous sûr de vouloir annuler cette demande ?')) {
                fetch('cancel_request.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({request_id: requestId})
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        location.reload();
                    } else {
                        alert('Erreur lors de l\'annulation');
                    }
                });
            }
        }
    </script>
</body>
</html>
