# Configuration Base de Données - Infrastructure Cloud Éducatif

## Vue d'ensemble

Cette base de données MySQL gère une infrastructure cloud privée dédiée à l'enseignement, permettant aux professeurs de créer et gérer des machines virtuelles pour leurs cours.

## Structure Principale

### Gestion des Utilisateurs
- **`users`** : Stocke les comptes (admin, professeur, étudiant) avec authentification
- **`courses`** : Cours associés aux professeurs

### Infrastructure VM
- **`vm_types`** : Types de VM prédéfinis (E3e-S6, E4e-S8-LD, Web-Server, Database-Server)
- **`services`** : Services installables (Docker, Apache, MySQL, PostgreSQL, etc.)
- **`vm_type_services`** : Association entre types de VM et services disponibles

### Gestion des Demandes
- **`requests`** : Demandes de VM avec statut (pending → approved → deployed)
- **`request_services`** : Services supplémentaires demandés
- **`vm_instances`** : Instances VM déployées avec informations techniques

### Attribution et Réseau
- **`assignments`** : Attribution des VM aux étudiants
- **`ip_pool`** : Pool d'adresses IP (10.20.32.5 à 10.20.33.254)

## Fonctionnalités Clés

### Types de VM Prédéfinis
```
E3e-S6         : 2 CPU, 1GB RAM, 20GB - Standard S6
E4e-S8-LD      : 4 CPU, 2GB RAM, 40GB - Avancé licence
Web-Server     : 2 CPU, 1GB RAM, 30GB - Serveur web
Database-Server: 4 CPU, 4GB RAM, 50GB - Base de données
```

### Services Disponibles
- **Développement** : Docker, Node.js, Python, Git
- **Web** : Apache, Nginx
- **Base de données** : MySQL, PostgreSQL

### Workflow des Demandes
1. **Création** : Professeur/étudiant demande une VM
2. **Validation** : Admin approuve la demande
3. **Provisioning** : Déploiement automatique avec Vagrant
4. **Attribution** : Assignation aux étudiants
5. **Monitoring** : Intégration Zabbix pour surveillance

### VM Partagées
- Support des VM de groupe (1-10 étudiants par VM)
- Gestion des accès SSH
- Attribution multiple avec contrôle d'accès

## Configuration Réseau

La base gère automatiquement l'attribution d'IP dans la plage `10.20.32.5` à `10.20.33.254`, avec suivi de l'utilisation et libération automatique lors de la suppression des VM.

## Sécurité

- Gestion des clés SSH par VM
- Contrôle d'accès basé sur les rôles
- Possibilité de bloquer l'accès SSH
- Traçabilité complète des actions