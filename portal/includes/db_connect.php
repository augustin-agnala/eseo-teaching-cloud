<?php
require_once 'config.php';

// Connexion à la base de données avec MySQLi
$mysqli = new mysqli(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_NAME);

// Vérifier la connexion
if ($mysqli->connect_error) {
    die("Erreur de connexion à la base de données: " . $mysqli->connect_error);
}

// Définir le charset UTF-8
$mysqli->set_charset("utf8");

// Fonction pour fermer la connexion
function close_db_connection() {
    global $mysqli;
    if ($mysqli) {
        $mysqli->close();
    }
}

// Fermer la connexion à la fin du script
register_shutdown_function('close_db_connection');
?>
