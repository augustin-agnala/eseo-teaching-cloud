<?php
// Création du premier compte administrateur, en ligne de commande uniquement.
// Version publiée : dans le projet d'origine ce fichier était une page web avec
// un mot de passe écrit en dur. Il lit maintenant l'environnement :
//   ADMIN_USERNAME=admin ADMIN_EMAIL=admin@example.com ADMIN_PASSWORD=... php add_admin.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db_connect.php';

$username   = env('ADMIN_USERNAME', 'admin');
$email      = env('ADMIN_EMAIL', 'admin@example.com');
$password   = env('ADMIN_PASSWORD', '');
$first_name = 'Admin';
$last_name  = 'System';
$role       = 'admin';

if (strlen($password) < 12) {
    fwrite(STDERR, "ADMIN_PASSWORD absent ou trop court (12 caractères minimum).\n");
    exit(1);
}

$check = $mysqli->prepare('SELECT id FROM users WHERE username = ? OR email = ?');
$check->bind_param('ss', $username, $email);
$check->execute();
if ($check->get_result()->num_rows > 0) {
    fwrite(STDERR, "Un utilisateur avec ce nom ou cet e-mail existe déjà.\n");
    exit(1);
}
$check->close();

$hashed_password = password_hash($password, PASSWORD_DEFAULT);
$stmt = $mysqli->prepare(
    'INSERT INTO users (username, password, role, email, first_name, last_name) VALUES (?, ?, ?, ?, ?, ?)'
);
$stmt->bind_param('ssssss', $username, $hashed_password, $role, $email, $first_name, $last_name);
if (!$stmt->execute()) {
    fwrite(STDERR, 'Erreur : ' . $stmt->error . "\n");
    exit(1);
}
echo "Compte administrateur « $username » créé.\n";
