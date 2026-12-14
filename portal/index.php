<?php
// Page d'accueil qui redirige vers la page de connexion
session_start();

// Si l'utilisateur est déjà connecté, rediriger vers la page appropriée
if (isset($_SESSION['user_id'])) {
    switch ($_SESSION['role']) {
        case 'admin':
            header("Location: admin/dashboard.php");
            break;
        case 'professor':
            header("Location: professor/dashboard.php");
            break;
        case 'student':
            header("Location: student/dashboard.php");
            break;
        default:
            header("Location: login.php");
    }
    exit;
}

// Sinon rediriger vers la page de connexion
header("Location: login.php");
exit;
?>
