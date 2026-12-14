-- CREATE DATABASE cloud_project;
USE cloud_project;

-- Supprimer les tables existantes si elles existent (dans l'ordre inverse des dépendances)
DROP TABLE IF EXISTS assignments;
DROP TABLE IF EXISTS vm_instances;
DROP TABLE IF EXISTS request_services;
DROP TABLE IF EXISTS requests;
DROP TABLE IF EXISTS vm_type_services;
DROP TABLE IF EXISTS services;
DROP TABLE IF EXISTS vm_types;
DROP TABLE IF EXISTS courses;
DROP TABLE IF EXISTS users;

-- Table des utilisateurs
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'professor', 'student') NOT NULL,
    email VARCHAR(100) NOT NULL,
    first_name VARCHAR(50),
    last_name VARCHAR(50),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    external_id VARCHAR(50) NULL COMMENT 'ID externe pour API école',
    INDEX idx_role (role)
) ENGINE=InnoDB;

-- Table des cours
CREATE TABLE courses (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    code VARCHAR(20) NOT NULL UNIQUE,
    description TEXT,
    professor_id INT NOT NULL,
    semester VARCHAR(20),
    year VARCHAR(10),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (professor_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Table des types de VM prédéfinis
CREATE TABLE vm_types (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(50) NOT NULL UNIQUE COMMENT 'Ex: E3e-S6, E4e-S8-LD',
    description TEXT,
    base_cpu INT NOT NULL,
    base_ram INT NOT NULL COMMENT 'RAM en MB',
    base_disk INT NOT NULL COMMENT 'Espace disque en GB',
    base_os VARCHAR(50) NOT NULL,
    vagrant_box VARCHAR(100) DEFAULT 'ubuntu/jammy64' COMMENT 'Box Vagrant à utiliser'
) ENGINE=InnoDB;

-- Table des services disponibles
CREATE TABLE services (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(50) NOT NULL UNIQUE,
    description TEXT,
    required_cpu INT DEFAULT 0,
    required_ram INT DEFAULT 0,
    required_disk INT DEFAULT 0,
    category ENUM('web', 'database', 'development', 'system') DEFAULT 'system',
    provision_script TEXT COMMENT 'Script de provisioning pour ce service',
    web_port INT DEFAULT NULL,
    web_path VARCHAR(255) DEFAULT '/'
) ENGINE=InnoDB;

-- Table de liaison entre types de VM et services
CREATE TABLE vm_type_services (
    vm_type_id INT NOT NULL,
    service_id INT NOT NULL,
    FOREIGN KEY (vm_type_id) REFERENCES vm_types(id) ON DELETE CASCADE,
    FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
    PRIMARY KEY (vm_type_id, service_id)
) ENGINE=InnoDB;

-- Table des demandes de VM
CREATE TABLE requests (
    id INT PRIMARY KEY AUTO_INCREMENT,
    requester_id INT NOT NULL,
    course_id INT NULL COMMENT 'Null si demande personnelle',
    vm_type_id INT NULL COMMENT 'Null si configuration personnalisée',
    custom_cpu INT,
    custom_ram INT,
    custom_disk INT,
    custom_os VARCHAR(50),
    vagrant_box VARCHAR(100),
    quantity INT NOT NULL DEFAULT 1,
    purpose ENUM('course', 'personal') DEFAULT 'course',
    status ENUM('pending', 'approved', 'rejected', 'provisioning', 'deployed', 'closed') DEFAULT 'pending',
    is_group_vm BOOLEAN NOT NULL DEFAULT FALSE,
    group_name VARCHAR(100) NULL,
    max_students_per_vm TINYINT UNSIGNED NOT NULL DEFAULT 1 
    COMMENT "Nombre maximum d'étudiants par VM (1-10)"
    CHECK (max_students_per_vm BETWEEN 1 AND 10),
    ssh_access_blocked BOOLEAN DEFAULT FALSE,
    deletion_requested BOOLEAN NOT NULL DEFAULT FALSE,
    deletion_reason TEXT NULL,
    notes TEXT,
    admin_comment TEXT,
    json_file_path VARCHAR(255) COMMENT 'Chemin vers le fichier JSON généré',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    approved_at DATETIME NULL,
    deployed_at DATETIME NULL,
    processed_by INT NULL,
    closed_at DATETIME NULL,
    FOREIGN KEY (requester_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL,
    FOREIGN KEY (vm_type_id) REFERENCES vm_types(id) ON DELETE SET NULL,
    FOREIGN KEY (processed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Table des services supplémentaires pour les demandes
CREATE TABLE request_services (
    request_id INT NOT NULL,
    service_id INT NOT NULL,
    FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE,
    FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
    PRIMARY KEY (request_id, service_id)
) ENGINE=InnoDB;

-- Table des instances de VM (CORRIGÉE)
CREATE TABLE vm_instances (
    id INT PRIMARY KEY AUTO_INCREMENT,
    request_id INT NOT NULL,
    name VARCHAR(50) NOT NULL UNIQUE,
    ip_address VARCHAR(15),
    ssh_private_key_path VARCHAR(255) COMMENT 'Chemin vers la clé privée SSH',
    ssh_public_key_path VARCHAR(255) COMMENT 'Chemin vers la clé publique SSH',
    vagrant_status ENUM('not_created', 'running', 'poweroff', 'aborted', 'saved') DEFAULT 'not_created',
    zabbix_hostid VARCHAR(50) COMMENT 'ID de l\'hôte dans Zabbix',
    zabbix_graph_url TEXT COMMENT 'URL des graphiques Zabbix',
    status ENUM('creating', 'active', 'stopped', 'terminated', 'error') DEFAULT 'creating',
    error_message TEXT COMMENT 'Message d\'erreur si échec',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    deployed_at DATETIME NULL,
    terminated_at DATETIME NULL,
    FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Table d'assignation des VM aux étudiants
CREATE TABLE assignments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    vm_instance_id INT NOT NULL,
    student_id INT NOT NULL,
    assigned_by INT NOT NULL COMMENT 'Professeur qui assigne',
    assigned_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (vm_instance_id) REFERENCES vm_instances(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_student_vm (vm_instance_id, student_id)
) ENGINE=InnoDB;

-- Ajouter une table pour gérer les adresses IP
CREATE TABLE ip_pool (
    id INT PRIMARY KEY AUTO_INCREMENT,
    ip_address VARCHAR(15) UNIQUE NOT NULL,
    is_used BOOLEAN DEFAULT FALSE,
    vm_instance_id INT NULL,
    assigned_at DATETIME NULL,
    FOREIGN KEY (vm_instance_id) REFERENCES vm_instances(id) ON DELETE SET NULL
);

-- Peupler la table IP avec la plage 10.20.28.5 à 10.20.31.254
DELIMITER $$
CREATE PROCEDURE populate_ip_pool()
BEGIN
    DECLARE i INT DEFAULT 5;
    DECLARE subnet INT DEFAULT 32;
    
    WHILE subnet <= 33 DO
        SET i = CASE WHEN subnet = 32 THEN 5 ELSE 1 END;
        WHILE i <= 254 DO
            INSERT IGNORE INTO ip_pool (ip_address) VALUES (CONCAT('10.20.', subnet, '.', i));
            SET i = i + 1;
        END WHILE;
        SET subnet = subnet + 1;
    END WHILE;
END$$
DELIMITER ;

CALL populate_ip_pool();
DROP PROCEDURE populate_ip_pool;

-- Données initiales
INSERT INTO vm_types (name, description, base_cpu, base_ram, base_disk, base_os, vagrant_box)
VALUES 
('E3e-S6', 'Machine virtuelle standard pour semestre 6', 2, 1024, 20, 'Ubuntu 22.04', 'ubuntu/jammy64'),
('E4e-S8-LD', 'Machine virtuelle avancée pour licence et développement', 4, 2048, 40, 'Ubuntu 22.04', 'ubuntu/jammy64'),
('Web-Server', 'Serveur web avec Apache/Nginx', 2, 1024, 30, 'Ubuntu 22.04', 'ubuntu/jammy64'),
('Database-Server', 'Serveur de base de données', 4, 4096, 50, 'Ubuntu 22.04', 'ubuntu/jammy64');

INSERT INTO services (name, description, required_cpu, required_ram, required_disk, category, provision_script)
VALUES 
('Docker', 'Conteneurisation Docker', 1, 512, 10, 'development', 'apt-get update && apt-get install -y docker.io && systemctl enable docker'),
('Apache', 'Serveur web Apache', 0, 256, 5, 'web', 'apt-get update && apt-get install -y apache2 && systemctl enable apache2'),
('Nginx', 'Serveur web Nginx', 0, 256, 5, 'web', 'apt-get update && apt-get install -y nginx && systemctl enable nginx'),
('MySQL', 'Base de données MySQL', 1, 1024, 20, 'database', 'apt-get update && apt-get install -y mysql-server && systemctl enable mysql'),
('PostgreSQL', 'Base de données PostgreSQL', 1, 1024, 20, 'database', 'apt-get update && apt-get install -y postgresql && systemctl enable postgresql'),
('Node.js', 'Runtime JavaScript', 0, 512, 5, 'development', 'curl -fsSL https://deb.nodesource.com/setup_18.x | sudo -E bash - && apt-get install -y nodejs'),
('Python', 'Environnement Python', 0, 256, 5, 'development', 'apt-get update && apt-get install -y python3 python3-pip'),
('Git', 'Système de contrôle de version', 0, 128, 2, 'development', 'apt-get update && apt-get install -y git');

-- Cours de test
INSERT INTO courses (name, code, description, professor_id, semester, year)
VALUES 
('Programmation Web', 'INFO301', 'Cours de développement web avec PHP/JavaScript', 2, 'S6', '2024-2025'),
('Base de données', 'INFO302', 'Conception et administration de bases de données', 2, 'S6', '2024-2025');
