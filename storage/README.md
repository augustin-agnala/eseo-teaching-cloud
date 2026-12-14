# Stockage partagé GlusterFS (incrément 3)

Volume GlusterFS répliqué sur trois nœuds (`replica 3`), monté par ses clients (le serveur Ansible notamment). Il est prévu pour porter les demandes de VM écrites par le portail (dossier `Web/`) et les dossiers de travail Vagrant, pour que la création d'une VM ne dépende pas d'une seule machine. C'est la tâche que j'ai prise en charge à l'incrément 3 (8 h prévues, 20 h passées).

| Fichier | Rôle |
|---|---|
| `Vagrantfile` | un nœud (`GLUSTER_NODE=1`, `2` ou `3`) avec un disque de 200 Go pour la brique |
| `setup-gluster.sh` | GlusterFS 10, disque de brique, ports, puis service systemd qui forme le cluster depuis le nœud 1 (`peer probe`, création et démarrage du volume) et monte le volume sur chaque nœud |
| `zabbix-agent-gluster.sh` | agent Zabbix sur le nœud |
| `zabbix_register_node.py` | déclare le nœud dans Zabbix par l'API JSON-RPC (groupe, modèle Linux, hôte) |
| `../ansible/vm-provisioning/scripts/client_gluster.sh` | montage côté client avec deux serveurs de secours (`backupvolfile-server`) |

```bash
for n in 1 2 3; do GLUSTER_NODE=$n vagrant up; done
vagrant ssh -c "sudo gluster volume info distributed-volume"
ZABBIX_USER=<a-remplir> ZABBIX_PASSWORD=<a-remplir> GLUSTER_NODE_NAME=gluster-node1 GLUSTER_NODE_IP=10.20.20.30 ./zabbix_register_node.py
```

## Modifications faites pour la publication

- Les trois copies du `Vagrantfile` (une par nœud) sont remplacées par un seul fichier paramétré ; le provisionnement par `setup-gluster.sh`, commenté dans l'archive, y est activé.
- Le script Python lit l'URL, le compte Zabbix et le nœud dans l'environnement au lieu de les avoir en dur, et n'affiche plus le jeton de session.
- Adresses ramenées sur le plan fictif, box Vagrant publique.

## Limite constatée

Le projet a noté que VirtualBox se prête mal à la haute disponibilité des disques de VM : le volume partagé protège les fichiers (demandes, Vagrantfiles), pas les disques des VM en cours d'exécution, qui restent sur leur hôte.
