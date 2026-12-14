#!/bin/bash

# Script de configuration du serveur DNS pour le projet ESEO Teaching Cloud
# Ce script installe et configure un serveur BIND9 
# Environnement: Ubuntu/Debian

# Couleurs pour une meilleure lisibilité
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[0;33m'
BLUE='\033[0;34m'
NC='\033[0m' # NC = No Color

# Fonction pour afficher les messages d'information
info() {
    echo -e "${BLUE}[INFO]${NC} $1"
}

# Fonction pour afficher les succès
success() {
    echo -e "${GREEN}[SUCCÈS]${NC} $1"
}

# Fonction pour afficher les avertissements
warning() {
    echo -e "${YELLOW}[AVERTISSEMENT]${NC} $1"
}

# Fonction pour afficher les erreurs
error() {
    echo -e "${RED}[ERREUR]${NC} $1"
}

# Fonction pour vérifier si une commande a réussi
check_status() {
    if [ $? -eq 0 ]; then
        success "$1"
    else
        error "$2"
        exit 1
    fi
}

# Vérifier si le script est exécuté en tant que root
if [ "$(id -u)" -ne 0 ]; then
   error "Ce script doit être exécuté en tant que root"
   exit 1
fi

# Variables de configuration
DNS_SERVER_IP="10.20.20.5"
DOMAIN="tpaas.lab.example"
NETWORK_SALLE="203.0.113.0/24"
NETWORK_WEB="10.20.0.0/22"
NETWORK_DB="10.20.10.0/26"
NETWORK_ADMIN="10.20.20.0/26"
NETWORK_PC4="10.20.30.0/27"
NETWORK_PC5="10.20.40.0/27"
NETWORK_DMZ="10.20.50.0/29"
EXTERNAL_DNS="203.0.113.2"
#DEFAULT_IP="10.20.20.1"
FIREWALL_IP="10.20.50.3" # Adresse interne du firewall 

# Variables pour les services spécifiques
LAMP1_IP="10.20.0.5"
LAMP2_IP="10.20.0.1"
MARIADB_IP="10.20.10.5"
ZABBIX_IP="10.20.20.7"
FIREWALL_EXT_IP="203.0.113.246" # À remplacer par l'adresse IP fixe fournie
ROUTER_DMZ_IP="10.20.50.5"

info "Début de l'installation et de la configuration du serveur DNS..."

# Mise à jour du système
info "Mise à jour du système..."
apt update && apt upgrade -y
check_status "Système mis à jour" "Échec de la mise à jour du système"

# Installation de BIND9
info "Installation de BIND9..."
apt install -y bind9 bind9utils bind9-doc dnsutils
check_status "BIND9 installé" "Échec de l'installation de BIND9"

# Sauvegarde des fichiers de configuration originaux
info "Sauvegarde des fichiers de configuration originaux..."
cp /etc/bind/named.conf /etc/bind/named.conf.backup
cp /etc/bind/named.conf.options /etc/bind/named.conf.options.backup
cp /etc/bind/named.conf.local /etc/bind/named.conf.local.backup
check_status "Fichiers de configuration sauvegardés" "Échec de la sauvegarde des fichiers de configuration"

# Configuration des options BIND
info "Configuration des options BIND..."
cat > /etc/bind/named.conf.options << EOF
options {
    directory "/var/cache/bind";

    // Forwarder vers le DNS de la salle de TP
    forwarders {
        ${EXTERNAL_DNS};
    };

    // Écouter sur l'interface du réseau Admin et loopback
    listen-on { 127.0.0.1; ${DNS_SERVER_IP}; };
    
    // Autoriser les requêtes depuis nos réseaux
    allow-query {
        localhost;
        ${NETWORK_SALLE};
        ${NETWORK_WEB};
        ${NETWORK_DB};
        ${NETWORK_ADMIN};
        ${NETWORK_PC4};
        ${NETWORK_PC5};
        ${NETWORK_DMZ};
    };

    // Transferts de zone restreints
    allow-transfer { none; };

    // Désactiver les requêtes récursives depuis l'extérieur
    recursion yes;
    allow-recursion {
        localhost;
        ${NETWORK_SALLE};
        ${NETWORK_WEB};
        ${NETWORK_DB};
        ${NETWORK_ADMIN};
        ${NETWORK_PC4};
        ${NETWORK_PC5};
        ${NETWORK_DMZ};
    };

    // Sécurité additionnelle
    version none;
    auth-nxdomain no;
    
    dnssec-validation auto;
    
    // Si BIND reçoit une requête DHCP, la transmettre à DHCP
    empty-zones-enable no;
    
    // Fichier de statistiques
    statistics-file "/var/log/bind/named.stats";
};
EOF
check_status "Options BIND configurées" "Échec de la configuration des options BIND"

# Création du répertoire pour les logs
info "Création du répertoire pour les logs..."
mkdir -p /var/log/bind
chown bind:bind /var/log/bind
check_status "Répertoire pour les logs créé" "Échec de la création du répertoire pour les logs"


# Configuration de l'interface réseau
info "Configuration de l'interface réseau..."
cat > /etc/netplan/01-dns-config.yaml << EOF
network:
  version: 2
  ethernets:
    ens33:  # Remplacer par le nom de votre interface réseau si différent
      addresses: [${DNS_SERVER_IP}/26]
      routes:
        - to: default
          via: ${DEFAULT_IP}
      nameservers:
        addresses: [127.0.0.1, ${EXTERNAL_DNS}]
EOF
check_status "Configuration réseau créée" "Échec de la création de la configuration réseau"

# Appliquer la configuration réseau
info "Application de la configuration réseau..."
netplan apply
check_status "Configuration réseau appliquée" "Échec de l'application de la configuration réseau"

# Vérification de la configuration BIND
info "Vérification de la configuration BIND..."
named-checkconf
check_status "Configuration BIND valide" "Configuration BIND invalide"

# Redémarrage du service BIND
info "Redémarrage du service BIND..."
systemctl restart bind9
check_status "Service BIND redémarré" "Échec du redémarrage du service BIND"

# Vérification que le service est actif
info "Vérification que le service est actif..."
systemctl status bind9 | grep "active (running)"
check_status "Service BIND actif et en cours d'exécution" "Service BIND non actif"

# Activation du service au démarrage
info "Activation du service au démarrage..."
systemctl enable bind9
check_status "Service BIND activé au démarrage" "Échec de l'activation du service BIND au démarrage"

# Test de résolution de noms
info "Test de résolution de noms..."
host -a dns.${DOMAIN} localhost
check_status "Résolution de noms fonctionnelle" "Problème avec la résolution de noms"

# Ajout d'une entrée dans /etc/resolv.conf pour utiliser notre DNS localement
info "Configuration du serveur pour utiliser le DNS local..."
cat > /etc/resolv.conf << EOF
nameserver 127.0.0.1
nameserver ${EXTERNAL_DNS}
search ${DOMAIN}
EOF
check_status "Serveur configuré pour utiliser le DNS local" "Échec de la configuration du serveur pour utiliser le DNS local"

# Configurer la persistance de /etc/resolv.conf
info "Configuration de la persistance de /etc/resolv.conf..."
chattr +i /etc/resolv.conf
check_status "Persistance de /etc/resolv.conf configurée" "Échec de la configuration de la persistance de /etc/resolv.conf"

# Tests finaux
info "Tests finaux..."
echo "Test de résolution directe (domaine -> IP):"
host dns.${DOMAIN}
host lamp1.${DOMAIN}
host mariadb.${DOMAIN}
host zabbix.${DOMAIN}

echo "Test de résolution inverse (IP -> domaine):"
host ${DNS_SERVER_IP}
host ${LAMP1_IP}
host ${MARIADB_IP}
host ${ZABBIX_IP}