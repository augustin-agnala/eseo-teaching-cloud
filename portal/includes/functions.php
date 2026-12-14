<?php
require_once 'config.php';

// Fonctions utilitaires de base
function sanitize_input($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

function redirect($url) {
    header("Location: $url");
    exit();
}

function check_login($required_role = null) {
    if (!isset($_SESSION['user_id'])) {
        redirect('../login.php');
    }
    if ($required_role && $_SESSION['role'] !== $required_role) {
        redirect('../login.php');
    }
}

function allocate_ip_address($vm_id, $mysqli) {
    // Récupérer la prochaine IP disponible dans la table ip_pool
    $sql = "SELECT ip_address FROM ip_pool WHERE is_used = FALSE ORDER BY INET_ATON(ip_address) LIMIT 1";
    if ($result = $mysqli->query($sql)) {
        $row = $result->fetch_assoc();
        if ($row) {
            $ip = $row['ip_address'];
            // Marquer l'IP comme utilisée
            $sql = "UPDATE ip_pool SET is_used = TRUE, vm_instance_id = ?, assigned_at = NOW() WHERE ip_address = ?";
            if ($stmt = $mysqli->prepare($sql)) {
                $stmt->bind_param("is", $vm_id, $ip);
                $stmt->execute();
                $stmt->close();
                return $ip;
            }
        }
    }
    return null;
}


// Fonctions de gestion des demandes (avec groupes)
function get_user_requests($user_id, $mysqli) {
    $sql = "SELECT r.*, 
                   c.name as course_name, 
                   c.code as course_code, 
                   vt.name as vm_type_name,
                   r.is_group_vm,
                   r.group_name,
                   COUNT(vi.id) as vm_count
            FROM requests r 
            LEFT JOIN courses c ON r.course_id = c.id 
            LEFT JOIN vm_types vt ON r.vm_type_id = vt.id
            LEFT JOIN vm_instances vi ON r.id = vi.request_id
            WHERE r.requester_id = ?
            GROUP BY r.id
            ORDER BY r.created_at DESC";

    $requests = [];
    if ($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $requests[] = $row;
        }
        $stmt->close();
    }
    return $requests;
}

function get_vm_instances_by_request($request_id, $mysqli) {
    $sql = "SELECT vi.*, 
                   r.is_group_vm, 
                   r.group_name,
                   r.max_students_per_vm,
                   GROUP_CONCAT(CONCAT(u.first_name, ' ', u.last_name) SEPARATOR ', ') as members,
                   a.student_id,
                   u.first_name,
                   u.last_name
            FROM vm_instances vi 
            JOIN requests r ON vi.request_id = r.id
            LEFT JOIN assignments a ON vi.id = a.vm_instance_id 
            LEFT JOIN users u ON a.student_id = u.id 
            WHERE vi.request_id = ? AND vi.status != 'terminated'
            GROUP BY vi.id
            ORDER BY vi.name";

    $vms = [];
    if ($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $request_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $vms[] = $row;
        }
        $stmt->close();
    }
    return $vms;
}

// Génération de la configuration JSON (avec gestion des groupes)
function generate_vm_config_json($request_id, $mysqli) {
    // Récupérer les détails de la demande avec toutes les informations
    $sql = "SELECT r.*, 
                   vt.name as vm_type_name, vt.vagrant_box, vt.base_cpu, vt.base_ram, vt.base_disk, vt.base_os,
                   u.username as requester_username, u.first_name as requester_first_name, u.last_name as requester_last_name, u.role as requester_role,
                   c.name as course_name, c.code as course_code, c.semester, c.year
            FROM requests r 
            LEFT JOIN vm_types vt ON r.vm_type_id = vt.id 
            JOIN users u ON r.requester_id = u.id
            LEFT JOIN courses c ON r.course_id = c.id
            WHERE r.id = ?";

    $request = null;
    if ($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $request_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $request = $result->fetch_assoc();
        $stmt->close();
    }

    if (!$request) return false;

    // Récupérer les services demandés
    $services = [];
    $sql = "SELECT s.id, s.name, s.description, s.category, s.required_cpu, s.required_ram, s.required_disk 
            FROM request_services rs 
            JOIN services s ON rs.service_id = s.id 
            WHERE rs.request_id = ?";
    if ($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $request_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($service = $result->fetch_assoc()) {
            $services[] = $service;
        }
        $stmt->close();
    }

    // Déterminer la configuration finale (type prédéfini ou personnalisé)
    $vm_configuration = [];
    if ($request['vm_type_id']) {
        $vm_configuration = [
            'type' => 'predefined',
            'vm_type_id' => $request['vm_type_id'],
            'vm_type_name' => $request['vm_type_name'],
            'vagrant_box' => $request['vagrant_box'],
            'cpu' => $request['base_cpu'],
            'ram' => $request['base_ram'],
            'disk' => $request['base_disk'],
            'os' => $request['base_os']
        ];
    } else {
        $vm_configuration = [
            'type' => 'custom',
            'vm_type_id' => null,
            'vm_type_name' => null,
            'vagrant_box' => $request['vagrant_box'] ?: VAGRANT_DEFAULT_BOX,
            'cpu' => $request['custom_cpu'],
            'ram' => $request['custom_ram'],
            'disk' => $request['custom_disk'],
            'os' => $request['custom_os'] ?: 'Ubuntu 22.04'
        ];
    }

    // Calculer les ressources totales avec les services
    $total_cpu = $vm_configuration['cpu'];
    $total_ram = $vm_configuration['ram'];
    $total_disk = $vm_configuration['disk'];
    foreach ($services as $service) {
        $total_cpu += $service['required_cpu'];
        $total_ram += $service['required_ram'];
        $total_disk += $service['required_disk'];
    }

    // Générer la configuration JSON complète
    $config = [
        'metadata' => [
            'request_id' => $request_id,
            'generated_at' => date('Y-m-d H:i:s'),
            'status' => $request['status']
        ],
        'requester' => [
            'id' => $request['requester_id'],
            'username' => $request['requester_username'],
            'first_name' => $request['requester_first_name'],
            'last_name' => $request['requester_last_name'],
            'role' => $request['requester_role']
        ],
        'request_details' => [
            'purpose' => $request['purpose'],
            'quantity' => $request['quantity'],
            'notes' => $request['notes'],
            'created_at' => $request['created_at'],
            'approved_at' => $request['approved_at'],
            'is_group_vm' => $request['is_group_vm'],
            'group_name' => $request['group_name'],
            'max_students_per_vm' => $request['max_students_per_vm']
        ],
        'course_info' => $request['course_id'] ? [
            'course_id' => $request['course_id'],
            'course_name' => $request['course_name'],
            'course_code' => $request['course_code'],
            'semester' => $request['semester'],
            'year' => $request['year']
        ] : null,
        'vm_configuration' => $vm_configuration,
        'resources' => [
            'base' => [
                'cpu' => $vm_configuration['cpu'],
                'ram' => $vm_configuration['ram'],
                'disk' => $vm_configuration['disk']
            ],
            'total_with_services' => [
                'cpu' => $total_cpu,
                'ram' => $total_ram,
                'disk' => $total_disk
            ]
        ],
        'services' => $services,
        'network' => [
            'base_ip' => VM_NETWORK_BASE,
            'start_ip' => VM_NETWORK_START + ($request_id * 10),
            'vm_ips' => []
        ],
        'vms' => []
    ];

    // Générer les informations pour chaque VM
    for ($i = 1; $i <= $request['quantity']; $i++) {
        $vm_name = $request['is_group_vm'] 
            ? strtolower(str_replace(' ', '-', $request['group_name']))."-vm-$i"
            : "vm-$request_id-$i";
        $vm_ip = VM_NETWORK_BASE . (VM_NETWORK_START + ($request_id * 10) + $i);

        $config['network']['vm_ips'][] = $vm_ip;
        $config['vms'][] = [
            'name' => $vm_name,
            'ip_address' => $vm_ip,
            'ssh_key_paths' => [
                'private_key' => SSH_KEYS_PATH . "{$vm_name}_private_key",
                'public_key' => SSH_KEYS_PATH . "{$vm_name}_public_key"
            ]
        ];
    }

    // Sauvegarder le fichier JSON
    $filename = "vm_config_request_{$request_id}.json";
    $filepath = JSON_CONFIGS_PATH . $filename;
    if (file_put_contents($filepath, json_encode($config, JSON_PRETTY_PRINT))) {
        // Mettre à jour la base de données avec le chemin du fichier
        $sql = "UPDATE requests SET json_file_path = ?, status = 'provisioning' WHERE id = ?";
        if ($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param("si", $filepath, $request_id);
            $stmt->execute();
            $stmt->close();
        }
        return $filepath;
    }
    return false;
}

function create_vm_instances($request_id, $mysqli) {
    // Générer le fichier de configuration JSON
    $json_path = generate_vm_config_json($request_id, $mysqli);
    if (!$json_path) return false;

    // Récupérer les détails de la demande
    $sql = "SELECT * FROM requests WHERE id = ?";
    $request = null;
    if ($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $request_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $request = $result->fetch_assoc();
        $stmt->close();
    }
    if (!$request) return false;

    for ($i = 1; $i <= $request['quantity']; $i++) {
        $vm_name = $request['is_group_vm']
            ? strtolower(str_replace(' ', '-', $request['group_name']))."-vm-$i"
            : "vm-$request_id-$i";

        $ssh_private_key_path = SSH_KEYS_PATH . "{$vm_name}_private_key";
        $ssh_public_key_path = SSH_KEYS_PATH . "{$vm_name}_public_key";

        // 1. Insérer la VM sans IP (temporairement)
        $sql = "INSERT INTO vm_instances (request_id, name, status, ssh_private_key_path, ssh_public_key_path) 
                VALUES (?, ?, 'creating', ?, ?)";
        if ($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param("isss", $request_id, $vm_name, $ssh_private_key_path, $ssh_public_key_path);
            $stmt->execute();
            $vm_id = $mysqli->insert_id;
            $stmt->close();

            // Après avoir inséré la VM sans IP, allouer l'IP depuis ip_pool :
            $ip_address = allocate_ip_address($vm_id, $mysqli);
            $sql = "UPDATE vm_instances SET ip_address = ? WHERE id = ?";
            if ($stmt = $mysqli->prepare($sql)) {
                $stmt->bind_param("si", $ip_address, $vm_id);
                $stmt->execute();
                $stmt->close();
            }

            // 4. Générer un ID Zabbix simulé
            $zabbix_hostid = "host_" . $vm_id . "_" . uniqid();
            $zabbix_graph_url = ZABBIX_SERVER_URL . "/graphs.php?hostid=" . $zabbix_hostid;
            $sql = "UPDATE vm_instances SET zabbix_hostid = ?, zabbix_graph_url = ? WHERE id = ?";
            if ($stmt = $mysqli->prepare($sql)) {
                $stmt->bind_param("ssi", $zabbix_hostid, $zabbix_graph_url, $vm_id);
                $stmt->execute();
                $stmt->close();
            }
        }
    }
    // Mettre à jour le statut de la demande
    $sql = "UPDATE requests SET status = 'provisioning' WHERE id = ?";
    if ($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $request_id);
        $stmt->execute();
        $stmt->close();
    }
    return true;
}

// Fonctions utilitaires pour les services
function calculate_service_requirements($service_ids, $mysqli) {
    if (empty($service_ids)) return ['cpu' => 0, 'ram' => 0, 'disk' => 0];

    $placeholders = str_repeat('?,', count($service_ids) - 1) . '?';
    $sql = "SELECT SUM(required_cpu) as total_cpu, SUM(required_ram) as total_ram, SUM(required_disk) as total_disk 
            FROM services WHERE id IN ($placeholders)";
    if ($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param(str_repeat('i', count($service_ids)), ...$service_ids);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        return [
            'cpu' => $row['total_cpu'] ?? 0,
            'ram' => $row['total_ram'] ?? 0,
            'disk' => $row['total_disk'] ?? 0
        ];
    }
    return ['cpu' => 0, 'ram' => 0, 'disk' => 0];
}

// Fonctions de gestion des clés SSH
function get_ssh_key_content($vm_id, $key_type = 'private') {
    global $mysqli;
    $sql = "SELECT ssh_private_key_path, ssh_public_key_path, name FROM vm_instances WHERE id = ?";
    if ($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $vm_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $vm = $result->fetch_assoc();
        $stmt->close();
        if ($vm) {
            $key_path = ($key_type === 'private') ? $vm['ssh_private_key_path'] : $vm['ssh_public_key_path'];
            if (file_exists($key_path)) {
                return [
                    'content' => file_get_contents($key_path),
                    'filename' => $vm['name'] . '_' . $key_type . '_key' . ($key_type === 'public' ? '.pub' : '')
                ];
            }
        }
    }
    return false;
}

// Fonction de vérification d'accès (améliorée, pour étudiants et groupes)
function check_vm_access($vm_id, $user_id, $user_role) {
    global $mysqli;
    $sql = "SELECT vi.*, r.requester_id, a.student_id 
            FROM vm_instances vi 
            JOIN requests r ON vi.request_id = r.id 
            LEFT JOIN assignments a ON vi.id = a.vm_instance_id 
            WHERE vi.id = ?";
    if ($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $vm_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $vm = $result->fetch_assoc();
        $stmt->close();
        if ($vm) {
            // Admin a accès à tout
            if ($user_role === 'admin') return true;
            // Demandeur de la VM
            if ($vm['requester_id'] == $user_id) return true;
            // Étudiant assigné à la VM
            if ($vm['student_id'] == $user_id) return true;
        }
    }
    return false;
}

// Fonction de monitoring (détaillée, avec simulation Zabbix)
function get_vm_monitoring_data($vm_id) {
    global $mysqli;
    $sql = "SELECT status, deployed_at, zabbix_graph_url, ip_address FROM vm_instances WHERE id = ?";
    $vm_status = null;
    if ($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $vm_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $vm_status = $result->fetch_assoc();
        $stmt->close();
    }

    // Si la VM n'est pas active, retourner des données vides
    if (!$vm_status || $vm_status['status'] !== 'active') {
        return [
            'cpu_usage' => 0,
            'memory_usage' => 0,
            'disk_usage' => 0,
            'network_in' => '0 KB/s',
            'network_out' => '0 KB/s',
            'uptime' => '0 heures',
            'load_average' => '0.00',
            'processes' => 0,
            'last_update' => 'VM non active',
            'status' => 'inactive',
            'graph_url' => '#'
        ];
    }

    // Calculer l'uptime depuis le déploiement
    $deployed_time = strtotime($vm_status['deployed_at']);
    $uptime_hours = floor((time() - $deployed_time) / 3600);

    // Données simulées mais réalistes
    return [
        'cpu_usage' => rand(10, 80),
        'memory_usage' => rand(20, 70),
        'disk_usage' => rand(15, 60),
        'network_in' => rand(100, 1000) . ' KB/s',
        'network_out' => rand(50, 500) . ' KB/s',
        'uptime' => $uptime_hours . ' heures',
        'load_average' => number_format(rand(1, 300) / 100, 2),
        'processes' => rand(50, 200),
        'last_update' => date('Y-m-d H:i:s'),
        'status' => 'active',
        'graph_url' => $vm_status['zabbix_graph_url'] ?? '#',
        'ip' => $vm_status['ip_address'] ?? 'N/A'
    ];
}

// Fonction pour récupérer les VM assignées à un étudiant (pour l'interface étudiant)
function get_student_vms($student_id, $mysqli) {
    $sql = "SELECT vi.*, 
                   r.purpose, 
                   r.is_group_vm, 
                   r.group_name,
                   a.assigned_at
            FROM assignments a
            JOIN vm_instances vi ON a.vm_instance_id = vi.id
            JOIN requests r ON vi.request_id = r.id
            WHERE a.student_id = ?
            ORDER BY a.assigned_at DESC";
    $vms = [];
    if ($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $vms[] = $row;
        }
        $stmt->close();
    }
    return $vms;
}

// Fonction pour récupérer les services web d'une VM (pour l'interface étudiant)
function get_web_services_for_vm($vm_id, $mysqli) {
    $sql = "SELECT s.name, s.web_port, s.web_path,
                   CONCAT('http://', vi.ip_address, ':', COALESCE(s.web_port, 80), COALESCE(s.web_path, '/')) as url
            FROM request_services rs
            JOIN services s ON rs.service_id = s.id
            JOIN vm_instances vi ON rs.request_id = vi.request_id
            WHERE vi.id = ? AND s.category = 'web' AND s.web_port IS NOT NULL";

    $services = [];
    if ($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $vm_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $services[] = $row;
        }
        $stmt->close();
    }
    return $services;
}


// Fonction pour vérifier la capacité d'assignation à une VM (pour les groupes)
function can_assign_to_vm($vm_id, $mysqli) {
    $sql = "SELECT r.max_students_per_vm, COUNT(a.id) as current_assignments
            FROM vm_instances vi
            JOIN requests r ON vi.request_id = r.id
            LEFT JOIN assignments a ON vi.id = a.vm_instance_id
            WHERE vi.id = ?
            GROUP BY vi.id";
    if ($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $vm_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $data = $result->fetch_assoc();
        $stmt->close();
        if ($data) {
            return $data['current_assignments'] < $data['max_students_per_vm'];
        }
    }
    return false;
}

// Fonctions utilitaires générales
function format_bytes($size, $precision = 2) {
    $units = array('B', 'KB', 'MB', 'GB', 'TB');
    for ($i = 0; $size > 1024 && $i < count($units) - 1; $i++) {
        $size /= 1024;
    }
    return round($size, $precision) . ' ' . $units[$i];
}

function time_ago($datetime) {
    $time = time() - strtotime($datetime);
    if ($time < 60) return 'à l\'instant';
    if ($time < 3600) return floor($time/60) . ' min';
    if ($time < 86400) return floor($time/3600) . ' h';
    if ($time < 2592000) return floor($time/86400) . ' j';
    if ($time < 31536000) return floor($time/2592000) . ' mois';
    return floor($time/31536000) . ' ans';
}

function get_status_badge_class($status) {
    switch ($status) {
        case 'pending': return 'warning';
        case 'approved': return 'success';
        case 'rejected': return 'danger';
        case 'provisioning': return 'info';
        case 'deployed': return 'success';
        case 'closed': return 'secondary';
        case 'active': return 'success';
        case 'creating': return 'info';
        case 'stopped': return 'warning';
        case 'terminated': return 'danger';
        case 'error': return 'danger';
        default: return 'secondary';
    }
}

function get_status_icon($status) {
    switch ($status) {
        case 'pending': return 'fas fa-clock';
        case 'approved': return 'fas fa-check';
        case 'rejected': return 'fas fa-times';
        case 'provisioning': return 'fas fa-cogs';
        case 'deployed': return 'fas fa-rocket';
        case 'closed': return 'fas fa-archive';
        case 'active': return 'fas fa-play';
        case 'creating': return 'fas fa-spinner';
        case 'stopped': return 'fas fa-pause';
        case 'terminated': return 'fas fa-stop';
        case 'error': return 'fas fa-exclamation-triangle';
        default: return 'fas fa-question';
    }
}

// Fonction de nettoyage des fichiers
function cleanup_vm_files($vm_id) {
    global $mysqli;
    $sql = "SELECT name, ssh_private_key_path, ssh_public_key_path FROM vm_instances WHERE id = ?";
    if ($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $vm_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $vm = $result->fetch_assoc();
        $stmt->close();
        if ($vm) {
            if (file_exists($vm['ssh_private_key_path'])) unlink($vm['ssh_private_key_path']);
            if (file_exists($vm['ssh_public_key_path'])) unlink($vm['ssh_public_key_path']);
            return true;
        }
    }
    return false;
}

function get_vm_web_services($vm_id) {
    global $mysqli;
    
    $services = [];
    $sql = "SELECT s.name, s.description, 
                   CONCAT('http://', vi.ip_address, ':', s.web_port, s.web_path) as url
            FROM request_services rs
            JOIN services s ON rs.service_id = s.id
            JOIN vm_instances vi ON rs.request_id = vi.request_id
            WHERE vi.id = ? AND s.category = 'web'";
    
    if ($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $vm_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($service = $result->fetch_assoc()) {
            $services[] = $service;
        }
        $stmt->close();
    }
    
    return $services;
}

function get_web_service_url($vm_id) {
    // Implémentation basée sur votre configuration réelle
    return "#";
}

function delete_vm_and_update_all($vm_id, $mysqli) {
    // 1. Récupérer l'IP et la request_id de la VM
    $sql = "SELECT ip_address, request_id FROM vm_instances WHERE id = ?";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("i", $vm_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();

    if (!$row) return false;
    $ip_address = $row['ip_address'];
    $request_id = $row['request_id'];

    // 2. Libérer l'IP
    $sql = "UPDATE ip_pool SET is_used = FALSE, vm_instance_id = NULL, assigned_at = NULL WHERE ip_address = ?";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("s", $ip_address);
    $stmt->execute();
    $stmt->close();

    // 3. Supprimer les assignations
    $sql = "DELETE FROM assignments WHERE vm_instance_id = ?";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("i", $vm_id);
    $stmt->execute();
    $stmt->close();

    // 4. Marquer la VM comme terminée (pour garder une trace)
    $sql = "UPDATE vm_instances SET status = 'terminated' WHERE id = ?";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("i", $vm_id);
    $stmt->execute();
    $stmt->close();

    // 5. Si toutes les VM de la demande sont terminées, mettre à jour la demande
    $sql = "SELECT COUNT(*) as remaining FROM vm_instances WHERE request_id = ? AND status != 'terminated'";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("i", $request_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $remaining = $result->fetch_assoc()['remaining'];
    $stmt->close();

    if ($remaining == 0) {
        $sql = "UPDATE requests SET status = 'closed' WHERE id = ?";
        $stmt = $mysqli->prepare($sql);
        $stmt->bind_param("i", $request_id);
        $stmt->execute();
        $stmt->close();
    }
    return true;
}



// Fonction pour obtenir les statistiques globales
function get_global_stats($mysqli) {
    $stats = [
        'total_users' => 0,
        'total_professors' => 0,
        'total_students' => 0,
        'total_requests' => 0,
        'pending_requests' => 0,
        'active_vms' => 0,
        'total_courses' => 0
    ];
    // Statistiques des utilisateurs
    $sql = "SELECT role, COUNT(*) as count FROM users GROUP BY role";
    $result = $mysqli->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $stats['total_users'] += $row['count'];
            if ($row['role'] == 'professor') $stats['total_professors'] = $row['count'];
            if ($row['role'] == 'student') $stats['total_students'] = $row['count'];
        }
    }
    // Statistiques des demandes
    $sql = "SELECT status, COUNT(*) as count FROM requests GROUP BY status";
    $result = $mysqli->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $stats['total_requests'] += $row['count'];
            if ($row['status'] == 'pending') $stats['pending_requests'] = $row['count'];
        }
    }
    // VM actives
    $sql = "SELECT COUNT(*) as count FROM vm_instances WHERE status = 'active'";
    $result = $mysqli->query($sql);
    if ($result && $row = $result->fetch_assoc()) {
        $stats['active_vms'] = $row['count'];
    }
    // Cours totaux
    $sql = "SELECT COUNT(*) as count FROM courses";
    $result = $mysqli->query($sql);
    if ($result && $row = $result->fetch_assoc()) {
        $stats['total_courses'] = $row['count'];
    }
    return $stats;
}
?>
