<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login('student');

$message = '';

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $custom_cpu = (int)$_POST['custom_cpu'];
    $custom_ram = (int)$_POST['custom_ram'];
    $custom_disk = (int)$_POST['custom_disk'];
    $custom_os = sanitize_input($_POST['custom_os']);
    $vagrant_box = sanitize_input($_POST['vagrant_box']);
    $notes = sanitize_input($_POST['notes']);
    
    // Validation
    if ($custom_cpu < 1 || $custom_ram < 512 || $custom_disk < 10) {
        $message = '<div class="alert alert-danger">Configuration minimale requise : 1 CPU, 512 MB RAM, 10 GB Disque</div>';
    } else {
        $sql = "INSERT INTO requests (requester_id, purpose, custom_cpu, custom_ram, custom_disk, custom_os, vagrant_box, notes) 
                VALUES (?, 'personal', ?, ?, ?, ?, ?, ?)";
        
        if ($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param("iiiiiss", $_SESSION['user_id'], $custom_cpu, $custom_ram, $custom_disk, $custom_os, $vagrant_box, $notes);
            
            if ($stmt->execute()) {
                $message = '<div class="alert alert-success">Demande soumise avec succès !</div>';
            } else {
                $message = '<div class="alert alert-danger">Erreur lors de la soumission</div>';
            }
            $stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nouvelle Demande - Étudiant</title>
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

    <div class="container mt-4">
        <div class="row">
            <div class="col-12">
                <h2><i class="fas fa-plus-circle"></i> Nouvelle Demande Personnelle</h2>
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
            <div class="card">
                <div class="card-header">
                    <h5><i class="fas fa-cogs"></i> Configuration de la VM</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">CPU <span class="text-danger">*</span></label>
                                <input type="number" name="custom_cpu" class="form-control" min="1" max="8" value="2" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">RAM (MB) <span class="text-danger">*</span></label>
                                <input type="number" name="custom_ram" class="form-control" min="512" max="8192" step="128" value="1024" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Disque (GB) <span class="text-danger">*</span></label>
                                <input type="number" name="custom_disk" class="form-control" min="10" max="500" step="5" value="20" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Système d'exploitation</label>
                                <select name="custom_os" class="form-select">
                                    <option value="ubuntu/jammy64">Ubuntu 22.04 LTS</option>
                                    <option value="debian/bullseye64">Debian 11</option>
                                    <option value="centos/stream8">CentOS Stream 8</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Vagrant Box <span class="text-danger">*</span></label>
                                <input type="text" name="vagrant_box" class="form-control" 
                                       value="ubuntu/jammy64" required>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mt-4">
                <div class="card-header">
                    <h5><i class="fas fa-comment"></i> Justification</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label">Description de votre besoin</label>
                        <textarea name="notes" class="form-control" rows="4" 
                                  placeholder="Décrivez en détail l'utilisation prévue de cette VM (logiciels spécifiques, environnement requis, etc.)"></textarea>
                        <small class="form-text text-muted">Cette information aidera l'administrateur à valider votre demande</small>
                    </div>
                </div>
            </div>

            <div class="mt-4 text-center">
                <button type="submit" class="btn btn-success btn-lg">
                    <i class="fas fa-paper-plane"></i> Soumettre la demande
                </button>
                <a href="dashboard.php" class="btn btn-secondary btn-lg ms-2">
                    <i class="fas fa-times"></i> Annuler
                </a>
            </div>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
