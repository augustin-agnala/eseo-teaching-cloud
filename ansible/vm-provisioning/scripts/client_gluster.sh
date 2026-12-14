#!/bin/bash

# Script de configuration de glusterfs client Debian 12
# Version: 1.0

set -e  # Arrêter le script en cas d'erreur

# Couleurs pour l'affichage
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

# Fonction d'affichage des messages
log_info() {
    echo -e "${GREEN}[INFO]${NC} $1"
}

log_warn() {
    echo -e "${YELLOW}[WARN]${NC} $1"
}

log_error() {
    echo -e "${RED}[ERROR]${NC} $1"
}

# Vérification des prérequis
check_prerequisites() {
    log_info "Vérification des prérequis..."
    
    # Vérifier si on est root
    if [[ $EUID -ne 0 ]]; then
        log_error "Ce script doit être exécuté en tant que root"
        exit 1
    fi
    
    log_info "Prérequis validés"
}

# Mise à jour du système
update_system() {
    log_info "Mise à jour du système..."
    apt-get update
    log_info "Système mis à jour"
}

# Installation des paquets requis
install_packages() {
    log_info "Installation des paquets requis..."
    apt-get install -y \
        vim \
        wget \
        curl \
        tree \
        unzip \
        glusterfs-client
    log_info "Paquets installés avec succès"
}

# Configuration du fichier hosts
conf_hosts() {
    log_info "Configuration du fichier hosts"
    cat >> /etc/hosts << EOF
10.20.20.30   gluster-node1
10.20.20.31   gluster-node2
10.20.20.32   gluster-node3
EOF
    log_info "fichier hosts configuré avec succès"
}

# Configuration du montage
conf_fstab() {
    log_info "Configuration du fichier fstab"
    cat >> /etc/fstab << EOF
gluster-node1:/distributed-volume /mnt/glusterfs glusterfs defaults,_netdev,backupvolfile-server=gluster-node2,backupvolfile-server=gluster-node3 0 0
EOF
    log_info "fichier fstab configuré avec succès"
}

#Montage
montage() {
    log_info "Création du point de montage"
    mkdir -p /mnt/glusterfs
    log_info "Point de montage créé avec succès"
    log_info "Montage du Volume Glusterfs"
    mount -a
    if mount | grep -q glusterfs; then
        log_info "Le volume GlusterFS est monté." 
        if ls /mnt/glusterfs/tpaas &>/dev/null; then
            log_info "Le dossier /mnt/glusterfs/tpaas est accessible."
            ls -l /mnt/glusterfs/tpaas 
        else
            log_warn "ATTENTION : Le dossier /mnt/glusterfs/tpaas n'est pas accessible ou n'existe pas."
        fi
    else
        log_warn "ATTENTION : Le volume GlusterFS n'est pas monté." 
    fi
}

# Fonction principale
main() {
    log_info "Début de la configuration du client Gluster"
    
    check_prerequisites
    update_system
    install_packages
    conf_hosts
    conf_fstab
    montage
    
    log_info "Configuration terminée avec succès !"
}

# Exécution du script principal
main "$@"
