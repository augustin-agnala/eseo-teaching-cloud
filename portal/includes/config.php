<?php
// Configuration du portail TPaaS.
// Version publiée : toutes les valeurs sensibles ou propres à l'environnement
// sont lues dans les variables d'environnement (voir ../.env.example).
// Les valeurs par défaut ci-dessous ne contiennent aucun identifiant réel.

function env(string $name, $default = null)
{
    $value = getenv($name);
    return ($value === false || $value === '') ? $default : $value;
}

// Base de données (MariaDB, derrière HAProxy dans l'architecture HA)
define('DB_HOST', env('DB_HOST', 'localhost'));
define('DB_PORT', (int) env('DB_PORT', 3306));
define('DB_USERNAME', env('DB_USERNAME', 'tpaas'));
define('DB_PASSWORD', env('DB_PASSWORD', ''));
define('DB_NAME', env('DB_NAME', 'cloud_project'));

// Application
define('APP_NAME', 'Cloud VM Manager');
define('APP_VERSION', '1.0');
define('BASE_URL', env('BASE_URL', 'http://localhost/'));

// Chemins de travail (projets Vagrant, clés SSH, demandes JSON)
define('VAGRANT_PROJECTS_PATH', env('VAGRANT_PROJECTS_PATH', '/var/www/vagrant_projects/'));
define('SSH_KEYS_PATH', env('SSH_KEYS_PATH', '/var/www/ssh_keys/'));
define('JSON_CONFIGS_PATH', env('JSON_CONFIGS_PATH', '/var/www/vm_configs/'));

// Réseau des VM étudiantes
define('VM_NETWORK_BASE', env('VM_NETWORK_BASE', '10.20.32.'));
define('VM_NETWORK_START', (int) env('VM_NETWORK_START', 100));

// Valeurs Vagrant par défaut
define('VAGRANT_DEFAULT_BOX', env('VAGRANT_DEFAULT_BOX', 'ubuntu/jammy64'));
define('VAGRANT_MEMORY_DEFAULT', (int) env('VAGRANT_MEMORY_DEFAULT', 1024));
define('VAGRANT_CPU_DEFAULT', (int) env('VAGRANT_CPU_DEFAULT', 2));

// Zabbix
define('ZABBIX_SERVER_URL', env('ZABBIX_SERVER_URL', 'http://zabbix.lab.example'));
define('ZABBIX_API_URL', env('ZABBIX_API_URL', 'http://zabbix.lab.example/api_jsonrpc.php'));
define('ZABBIX_USERNAME', env('ZABBIX_USERNAME', ''));
define('ZABBIX_PASSWORD', env('ZABBIX_PASSWORD', ''));

// Jeton partagé avec le serveur Ansible pour api/vm_status_webhook.php
define('VM_WEBHOOK_TOKEN', env('VM_WEBHOOK_TOKEN', ''));

// Sessions
ini_set('session.cookie_lifetime', 3600); // 1 heure
ini_set('session.gc_maxlifetime', 3600);

date_default_timezone_set('Europe/Paris');

// Affichage des erreurs : APP_DEBUG=1 en développement uniquement
$debug = env('APP_DEBUG', '0') === '1';
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');

// Créer les répertoires de travail s'ils n'existent pas
foreach ([VAGRANT_PROJECTS_PATH, SSH_KEYS_PATH, JSON_CONFIGS_PATH] as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
}
