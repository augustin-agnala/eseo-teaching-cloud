# Ansible : création des VM à la demande et serveurs d'administration

Deux ensembles repris du projet, nettoyés (adresses fictives, secrets en variables `vault_*`, box Vagrant publique, noms anonymes).

## vm-provisioning/ : du formulaire à la VM

![Chaîne de création de VM](../docs/diagrams/provisionnement-vm.svg)

| Fichier | Rôle |
|---|---|
| `Vagrantfile` | VM du serveur Ansible (cron, client GlusterFS) |
| `scripts/process_check_cron.sh` | installe la tâche cron qui lance `process_requests.yml` chaque minute |
| `scripts/client_gluster.sh` | monte le volume GlusterFS répliqué sur trois nœuds |
| `playbooks/process_requests.yml` | cherche les demandes JSON et les traite une par une |
| `playbooks/tasks/process_single_request.yml` | lance `deploy_vm.yml` pour une demande, archive le fichier si tout s'est bien passé |
| `playbooks/deploy_vm.yml` | génère le Vagrantfile et démarre les VM |
| `playbooks/main.yml` | exécuté dans chaque VM : correspondance service demandé vers paquets apt |
| `playbooks/install_zabbix_agent.yml` | agent Zabbix 7.0 pointé vers le serveur de supervision |
| `playbooks/register_zabbix.yml` | déclaration d'un hôte et de ses déclencheurs dans Zabbix par l'API |
| `templates/Vagrantfile.j2` | gabarit Vagrant rempli à partir du JSON |

## admin-server/ : DNS et supervision

| Fichier | Rôle |
|---|---|
| `Vagrantfile` | deux VM : `dns-server` et `zabbix-server` dans le VLAN Admin |
| `playbooks/install_dns.yml` | BIND9 : zone interne, résolution récursive, routes statiques vers les VLAN, tests `dig` |
| `scripts/dns.sh` | même installation écrite en Bash, avec en plus la redirection (`forwarders`) vers le DNS de l'école |
| `playbooks/install_zabbix.yml` | serveur Zabbix 7.0 (paquets, `zabbix_server.conf`) |

## Lancer

```bash
cd ansible/vm-provisioning
cp vars/zabbix.yml.example vars/zabbix.yml
ansible-playbook playbooks/process_requests.yml -e requests_dir=/mnt/glusterfs/tpaas/vm_request
```

Les hôtes de `[vm_hosts]` doivent avoir VirtualBox et Vagrant installés, et l'utilisateur `ops` une clé SSH autorisée.

## Modifications faites pour la publication

| Fichier | Modification | Raison |
|---|---|---|
| `deploy_vm.yml` (ex `deploy_vm_2.yml`) | hôte de chargement en variable `request_loader` au lieu d'un nom d'hôte figé ; bloc commenté d'insertion MariaDB supprimé | il contenait un identifiant et une adresse réels |
| `process_requests.yml` | dossier des demandes en variable ; motif `*request_*.json` au lieu de `request_*.json` | le portail écrit `vm_config_request_<id>.json`, que l'ancien motif ne trouvait pas |
| `process_single_request.yml` | déplacé dans `tasks/` ; option `--ask-become-pass` retirée | c'est un fichier de tâches, pas un playbook ; il est lancé par cron, sans terminal pour saisir un mot de passe |
| `install_dns.yml` | `args: warn: false` retiré | option supprimée dans ansible-core 2.14 |
| `install_zabbix.yml` (admin) | `db_password` vient de `vault_zabbix_db_password` | mot de passe en clair dans l'archive |
| `register_zabbix.yml` | mot de passe API via `vault_zabbix_password` | idem |
| `Vagrantfile` | box `debian/bookworm64` ; script de base fourni par l'enseignant retiré | la box et le script d'origine venaient de l'école |
| `hosts.ini` | adresses fictives, utilisateur `ops`, lignes commentées retirées | confidentialité |

## Limites connues

- `register_zabbix.yml` utilise l'ancienne interface de la collection `community.zabbix` (`server_url`, `login_user`) et l'ancienne syntaxe des expressions de déclencheurs (`{hôte:clé.last()}`). Les versions récentes de la collection passent par le plugin de connexion `httpapi` et Zabbix 7 attend `last(/hôte/clé)`. Le playbook est publié tel qu'il a été écrit, non retesté.
- `install_zabbix_agent.yml` installe aussi Apache, PHP et MariaDB sur chaque VM : c'était le socle LAMP demandé pour les TP, pas une dépendance de l'agent.
- L'appel de `api/vm_status_webhook.php` (qui renseigne l'état de la VM et les chemins des clés SSH dans le portail) n'apparaît dans aucun playbook archivé ; les archives n'en contiennent que des appels de test (curl, script PHP). À rebrancher en fin de `deploy_vm.yml` pour une chaîne complète.
- La création de VM est séquentielle (une demande après l'autre) et suppose VirtualBox sur les hôtes ; le projet a noté que VirtualBox se prête mal à la haute disponibilité des disques de VM.
