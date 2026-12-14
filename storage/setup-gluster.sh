#!/bin/bash

# Mise à jour du système
apt-get update
apt-get upgrade -y

# Installation des dépendances
apt-get install -y software-properties-common gnupg2 curl

# Ajout du dépôt GlusterFS
wget -O - https://download.gluster.org/pub/gluster/glusterfs/10/rsa.pub | apt-key add -
echo "deb [arch=amd64] https://download.gluster.org/pub/gluster/glusterfs/10/LATEST/Debian/bookworm/amd64/apt bookworm main" > /etc/apt/sources.list.d/gluster.list

# Mise à jour et installation de GlusterFS
apt-get update
apt-get install -y glusterfs-server glusterfs-client python3 python3-pip python3-requests

# Démarrage et activation du service
systemctl start glusterd
systemctl enable glusterd

# Configuration du fichier hosts
cat >> /etc/hosts << EOF
10.20.20.30   gluster-node1
10.20.20.31   gluster-node2
10.20.20.32   gluster-node3
EOF

# Préparation du disque pour GlusterFS
if [ -b /dev/sdb ]; then
    # Formatage du disque
    mkfs.ext4 /dev/sdb
    
    # Création du point de montage
    mkdir -p /data/glusterfs/distributed
    
    # Montage du disque
    echo "/dev/sdb /data/glusterfs ext4 defaults 0 0" >> /etc/fstab
    mount -a
    
    # Création du répertoire brick
    mkdir -p /data/glusterfs/distributed/brick
fi

# Configuration du firewall (si ufw est installé)
if command -v ufw &> /dev/null; then
    ufw allow 24007:24008/tcp
    ufw allow 24009:24100/tcp
    ufw allow 38465:38467/tcp
    ufw allow 49152:49664/tcp
fi

# Script de configuration du cluster (à exécuter après le démarrage de toutes les VMs)
cat > /home/vagrant/configure-cluster.sh << 'EOF'
#!/bin/bash

HOSTNAME=$(hostname)

if [ "$HOSTNAME" = "gluster-node1" ]; then
    echo "Configuration du cluster depuis le nœud 1..."
    
    # Attendre que tous les nœuds soient disponibles
    echo "Attente de la disponibilité des autres nœuds..."
    for node in gluster-node2 gluster-node3; do
        while ! ping -c 1 $node &> /dev/null; do
            echo "Attente de $node..."
            sleep 5
        done
    done
    
    sleep 10
    
    # Ajout des pairs
    gluster peer probe gluster-node2
    gluster peer probe gluster-node3
    
    # Attendre que les pairs soient connectés
    sleep 5
    
    # Création du volume distribué répliqué
    gluster volume create distributed-volume replica 3 \
        gluster-node1:/data/glusterfs/distributed/brick \
        gluster-node2:/data/glusterfs/distributed/brick \
        gluster-node3:/data/glusterfs/distributed/brick force
    
    # Démarrage du volume
    gluster volume start distributed-volume
    
    # Montage du volume
    mkdir -p /mnt/glusterfs
    echo "localhost:/distributed-volume /mnt/glusterfs glusterfs defaults,_netdev 0 0" >> /etc/fstab
    mount -a
    
    # Création du répertoire tpaas avec les bons droits
    mkdir -p /mnt/glusterfs/tpaas
    chmod 755 /mnt/glusterfs/tpaas
    chown vagrant:vagrant /mnt/glusterfs/tpaas

    mkdir -p /mnt/glusterfs/tpaas/VirtualBox_VMs
    chmod 755 /mnt/glusterfs/tpaas/VirtualBox_VMs
    chown vagrant:vagrant /mnt/glusterfs/tpaas/VirtualBox_VMs

    mkdir -p /mnt/glusterfs/tpaas/Vagrants
    chmod 755 /mnt/glusterfs/tpaas/Vagrants
    chown vagrant:vagrant /mnt/glusterfs/tpaas/Vagrants

    mkdir -p /mnt/glusterfs/tpaas/Web
    chmod 755 /mnt/glusterfs/tpaas/Web
    chown vagrant:vagrant /mnt/glusterfs/tpaas/Web
    
    
    echo "Cluster GlusterFS configuré avec succès!"
    echo "Répertoire tpaas créé dans /mnt/glusterfs/tpaas"
    
else
    echo "Montage du volume sur $HOSTNAME..."
    
    # Attendre que le volume soit disponible
    while ! gluster volume info distributed-volume &> /dev/null; do
        echo "Attente de la création du volume..."
        sleep 10
    done
    
    # Montage du volume
    mkdir -p /mnt/glusterfs
    echo "localhost:/distributed-volume /mnt/glusterfs glusterfs defaults,_netdev 0 0" >> /etc/fstab
    mount -a
    
    echo "Volume monté sur $HOSTNAME"
fi
EOF

chmod +x /home/vagrant/configure-cluster.sh

# Création d'un service systemd pour configurer le cluster au démarrage
cat > /etc/systemd/system/gluster-cluster-setup.service << EOF
[Unit]
Description=GlusterFS Cluster Setup
After=glusterd.service
Wants=glusterd.service

[Service]
Type=oneshot
User=root
ExecStart=/home/vagrant/configure-cluster.sh
RemainAfterExit=yes

[Install]
WantedBy=multi-user.target
EOF

systemctl enable gluster-cluster-setup.service

echo "Installation de GlusterFS terminée. Le cluster sera configuré au prochain redémarrage."
