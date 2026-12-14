#!/bin/bash

# Script de configuration de l'agent Zabbix pour la supervision GlusterFS
# À exécuter sur chaque nœud GlusterFS

echo "Configuration de l'agent Zabbix pour la supervision GlusterFS..."

# Installation de l'agent Zabbix si nécessaire
if ! command -v zabbix_agentd &> /dev/null; then
    echo "Installation de l'agent Zabbix..."
    apt-get update
    apt-get install -y zabbix-agent
fi

# Configuration des paramètres personnalisés pour GlusterFS
cat > /etc/zabbix/zabbix_agentd.conf.d/glusterfs.conf << 'EOF'
# Configuration GlusterFS pour l'agent Zabbix

# Statut du service glusterd
UserParameter=gluster.service.status,systemctl is-active glusterd | grep -c "^active$"

# Nombre de volumes GlusterFS
UserParameter=gluster.volume.count,gluster volume list 2>/dev/null | wc -l

# Statut des volumes (retourne 1 si tous sont OK, 0 sinon)
UserParameter=gluster.volume.status,gluster volume status 2>/dev/null | grep -c "Y" | awk '{if($1>0) print 1; else print 0}'

# Informations sur les volumes
UserParameter=gluster.volume.info[*],gluster volume info $1 2>/dev/null | grep "^$2:" | awk '{print $2}'

# Nombre de peers connectés
UserParameter=gluster.peer.count,gluster peer status 2>/dev/null | grep "Number of Peers:" | awk '{print $4}'

# Statut des peers (retourne le nombre de peers connectés)
UserParameter=gluster.peer.connected,gluster peer status 2>/dev/null | grep -c "Connected"

# Utilisation de l'espace disque des briques GlusterFS
UserParameter=gluster.brick.space[*],df -h $1 | tail -1 | awk '{print $5}' | sed 's/%//'

# Statut des processus GlusterFS
UserParameter=gluster.process.count,ps aux | grep -c "[g]luster"

# Vérification de la connectivité réseau entre les nœuds
UserParameter=gluster.network.check[*],ping -c 1 -W 1 $1 >/dev/null 2>&1 && echo 1 || echo 0

# Surveillance des logs GlusterFS pour les erreurs
UserParameter=gluster.log.errors,tail -100 /var/log/glusterfs/glusterd.log | grep -c "ERROR"

# Surveillance de la charge I/O
UserParameter=gluster.io.wait,iostat 1 2 | tail -1 | awk '{print $4}'
EOF

# Configuration de l'agent Zabbix principal
cat > /etc/zabbix/zabbix_agentd.conf << EOF
# Configuration de l'agent Zabbix pour nœud GlusterFS

PidFile=/var/run/zabbix/zabbix_agentd.pid
LogFile=/var/log/zabbix/zabbix_agentd.log
LogFileSize=0
Server=10.20.20.7
ServerActive=10.20.20.7
Hostname=$(hostname)
Include=/etc/zabbix/zabbix_agentd.conf.d/*.conf
UnsafeUserParameters=1
Timeout=30
EOF

# Installation des outils nécessaires pour la supervision
apt-get install -y sysstat

# Création du répertoire de logs si nécessaire
mkdir -p /var/log/zabbix
chown zabbix:zabbix /var/log/zabbix

# Redémarrage et activation de l'agent Zabbix
systemctl restart zabbix-agent
systemctl enable zabbix-agent

# Vérification du statut
if systemctl is-active --quiet zabbix-agent; then
    echo "Agent Zabbix configuré et démarré avec succès."
    echo "Configuration GlusterFS ajoutée."
else
    echo "Erreur: L'agent Zabbix n'a pas démarré correctement."
    exit 1
fi

echo "Configuration terminée. L'agent Zabbix est prêt pour la supervision GlusterFS."
echo "Paramètres de supervision configurés:"
echo "- Statut du service glusterd"
echo "- État des volumes GlusterFS"
echo "- Connectivité des peers"
echo "- Utilisation de l'espace disque"
echo "- Surveillance des erreurs dans les logs"
echo "- Charge I/O du système"
