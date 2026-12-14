# ESEO Teaching Cloud : VM d'enseignement à la demande

Plateforme « lab as a service » sur six PC : un enseignant demande des machines virtuelles depuis un portail web et les reçoit configurées, sur un réseau segmenté, supervisé et sauvegardé.

![Ansible](https://img.shields.io/badge/Ansible-Vagrant-1f2937) ![OPNsense](https://img.shields.io/badge/OPNsense-Suricata-1f2937) ![MariaDB](https://img.shields.io/badge/MariaDB-Galera%20%2B%20HAProxy-1f2937) ![Zabbix](https://img.shields.io/badge/Zabbix-7.0-1f2937) ![PHP](https://img.shields.io/badge/PHP-portail-1f2937)

![Architecture réseau](docs/diagrams/architecture-reseau.svg)

> **English summary.** Small private "lab as a service" platform on six PCs (team of 6, February to June 2025): a PHP portal collects VM requests, an Ansible server picks them up from a GlusterFS share and builds the VMs with Vagrant and VirtualBox. VLANs behind a Cisco router and an OPNsense firewall with IDS, a 3-node MariaDB Galera cluster behind HAProxy, Zabbix monitoring, backups to a local VM and Google Drive. I was project lead; hands-on, I built the GlusterFS storage and co-built the portal and the VM provisioning chain.

## Vue d'ensemble

Projet du cycle ingénieur ESEO (2025), réalisé en équipe de six du 18/02/2025 au 11/06/2025, en trois incréments (jalons des 01/04, 07/05 et 11/06/2025, [organisation détaillée](docs/increments.md)) : un chef de projet et cinq référents (réseau, sécurité, sauvegarde, supervision, automatisation). Le besoin : remplacer des VM installées à la main sur chaque poste (fichiers OVA, Vagrant), sans sauvegarde ni accès extérieur, par une plateforme centralisée qui fournit ces environnements comme un petit cloud : demande, déploiement automatique, isolation, supervision, sauvegarde.

Matériel : six PC (Intel i5, 24 Go de RAM), un routeur et un switch Cisco, raccordés en 100 Mbit/s au réseau de la salle. Virtualisation VirtualBox, forge Gitea hébergée sur Azure.

![Portail, vue enseignant](docs/images/portail-professeur.png)

*Portail, vue professeur : VM de ses demandes, assignation aux étudiants.*

## Fonctionnalités

- **Portail web** PHP/MariaDB à trois rôles (administrateur, professeur, étudiant) : demandes de VM avec services à installer, validation, assignation aux étudiants, téléchargement des clés SSH.
- **Création automatique des VM** : un cron lit les demandes JSON sur le volume partagé, génère un Vagrantfile par demande et démarre des VM qui s'installent elles-mêmes (paquets demandés, agent Zabbix).
- **Réseau segmenté** : OPNsense avec IDS Suricata, routeur Cisco, quatre VLAN, ACL avec refus par défaut.
- **Base en haute disponibilité** : trois nœuds MariaDB Galera derrière HAProxy.
- **Stockage partagé** GlusterFS en `replica 3`.
- **Supervision** Zabbix de bout en bout, alertes vers Teams ; **sauvegarde** quotidienne chiffrée, locale et externalisée.

## Architecture

**Réseau** (schéma ci-dessus) : OPNsense entre le réseau de la salle et le réseau interne, routeur Cisco en router-on-a-stick, quatre VLAN (Web, Database, Admin, VM à la demande), ACL par VLAN avec refus par défaut. Détail et configurations : [network/](network/).

**Création d'une VM à la demande** :

![Chaîne de création de VM](docs/diagrams/provisionnement-vm.svg)

**Base de données en haute disponibilité** : trois nœuds MariaDB Galera derrière un HAProxy en TCP. Détail, corrections et test de bascule : [ha/](ha/).

![Chaîne HA de la base](docs/diagrams/chaine-ha-bdd.svg)

**Supervision** : agents Zabbix sur les serveurs, sur OPNsense et sur chaque VM créée, SNMP v2c pour le routeur et le switch, alertes vers Teams.

![Supervision Zabbix](docs/diagrams/supervision-zabbix.svg)

**Sauvegarde et reprise** : sauvegarde complète quotidienne vers une VM locale et vers Google Drive, chiffrée, dix versions gardées de chaque côté. Résumés : [PRA](docs/pra.md), [PSSI](docs/pssi.md).

![Sauvegarde et PRA](docs/diagrams/sauvegarde-pra.svg)

## Stack

| Domaine | Outils |
|---|---|
| Virtualisation, automatisation | VirtualBox, Vagrant, Ansible, Bash, cron |
| Réseau | Cisco IOS (VLAN 802.1Q, ACL étendues, DHCP, SNMP), OPNsense (NAT/PAT, Suricata) |
| Services | PHP, Nginx/Apache, MariaDB Galera, HAProxy, BIND9, GlusterFS |
| Supervision, sécurité | Zabbix 7.0 (agents, SNMP, API), Wazuh |
| Sauvegarde | mysqldump, gzip, openssl, rclone vers Google Drive |
| Tests, gestion de projet | Locust, iperf3, Squash TM, Gitea |

## Déploiement

La plateforme tournait sur six PC physiques et du matériel Cisco : elle ne se relance pas d'un bloc, chaque brique se reproduit séparément.

```bash
# Portail : PHP 8 + MariaDB
mysql < portal/bdd/projetbd.sql
cp portal/.env.example portal/.env    # puis exporter ces variables dans PHP-FPM
ADMIN_PASSWORD='<a-remplir>' php portal/add_admin.php

# Stockage partagé
cd storage && for n in 1 2 3; do GLUSTER_NODE=$n vagrant up; done

# Création de VM à partir des demandes
cd ansible/vm-provisioning
ansible-playbook playbooks/process_requests.yml -e requests_dir=/mnt/glusterfs/tpaas/vm_request

# HA de la base : voir ha/README.md ; réseau : coller network/*.ios en console
```

Toutes les adresses sont fictives (`10.20.0.0/16` en interne, `203.0.113.0/24` pour le réseau de la salle) ; les mots de passe et communautés SNMP sont à fournir (`changeme`, `<a-remplir>`, variables `vault_*`).

## Structure du dépôt

```
.
├── portal/            portail PHP (config par variables d'environnement, schéma SQL)
├── ansible/
│   ├── vm-provisioning/   cron, playbooks de création de VM, gabarit Vagrantfile
│   └── admin-server/      DNS BIND9 et serveur Zabbix
├── storage/           GlusterFS : Vagrantfile, installation, enregistrement Zabbix
├── ha/                haproxy.cfg, 60-galera.cnf, procédure et test de bascule
├── network/           configurations Cisco (switch, routeur), plan d'adressage
├── backup/            externalisation rclone avec rétention
└── docs/
    ├── diagrams/      sources Graphviz (.dot) et SVG générés
    ├── images/        capture du portail, graphiques Locust
    ├── increments.md  organisation, rôles, écarts de planning
    ├── pssi.md        résumé de la politique de sécurité
    ├── pra.md         résumé du PRA et de la stratégie de sauvegarde
    └── resultats-tests.md
```

## Résultats

Chiffres tirés des rapports archivés ([détail](docs/resultats-tests.md)) :

- **Test de charge Locust du portail** (07/05/2025) : 1 000 utilisateurs simultanés, 4 554 requêtes, 13,1 % d'échecs, temps de réponse médian 27 s, 95e centile 117 s. Le serveur web ne tenait pas cette charge ; la suite (répartition sur plusieurs serveurs web, nouveau test) n'a pas été faite.
- **Bascule Galera** (02/05/2025) : arrêt d'un nœud puis retour dans le cluster, conforme d'après la fiche de test. Pas de mesure de durée, pas de test de charge sur cette chaîne.
- **Débit** OPNsense vers Zabbix (iperf3) : 90 à 95 Mbit/s sur un lien de 100 Mbit/s.
- **Squash TM** (10 et 11/06/2025) : 104 cas sur 104 réussis pour l'automatisation, le réseau, la sécurité et la supervision ; 47 sur 53 pour les récits utilisateur du portail.
- **PRA** : objectifs de reprise de 20 min à 5 h selon le scénario ; seules la restauration depuis Google Drive et la bascule de la base ont été jouées.

## État du projet

- Code issu des archives du projet (dépôt final de l'incrément 3), sans réécriture de mémoire. Modifications de publication listées dans chaque dossier :
  - secrets retirés : identifiants de base et de Zabbix, jeton du webhook, mots de passe Cisco, communautés SNMP, mot de passe des statistiques HAProxy ;
  - `config.php` lit l'environnement ; `add_admin.php` ne fonctionne plus qu'en ligne de commande et n'affiche plus le mot de passe ; page de test du webhook retirée ;
  - adresses ramenées sur un plan fictif, noms de domaine en `lab.example`, noms des postes anonymes ;
  - fichiers convertis en UTF-8 et fins de ligne Unix ;
  - erreurs corrigées là où elles empêchaient la lecture ou le fonctionnement, chacune signalée dans le README du dossier (chemins Galera, motif des demandes JSON, `--ask-become-pass` sous cron, option Ansible supprimée).
- Points relevés à la relecture : identifiants en dur, page d'administration exposée, chemins incohérents entre le portail et Ansible.
- Vérifications : `ansible-playbook --syntax-check` sur chaque playbook, `yamllint`, `shellcheck`, `ruby -c` sur le Vagrantfile modifié, compilation du script Python. PHP non vérifié par `php -l` (pas d'interpréteur PHP sur la machine de préparation).
- Limite de conception : sans stockage partagé au niveau de l'hyperviseur, VirtualBox se prête mal à la haute disponibilité ; le volume GlusterFS protège des fichiers, pas les disques des VM.
- Le test de charge a porté sur le serveur web du portail, pas sur la chaîne HA de la base.

## Mon rôle

Chef de projet de l'équipe ; le reste du système est le travail des référents, que je coordonnais (plan VLSM, Cisco et ACL ; OPNsense, Suricata, Wazuh et PSSI ; Galera, HAProxy, sauvegardes et PRA ; Zabbix et tableaux de bord ; Vagrant et Ansible des serveurs d'administration).

- **Pilotage** : cahier des charges de chaque incrément, listes de tâches chiffrées en heures avec chaque référent, réunions et leurs synthèses, planning effectif avec justification des écarts, document d'état final du système. Dépôt Gitea du projet sous mon compte.
- **Stockage partagé GlusterFS** (incrément 3, ma tâche) : trois nœuds en `replica 3`, montage client avec serveurs de secours, déclaration des nœuds dans Zabbix ([storage/](storage/)). 8 h prévues, 20 h passées.
- **Serveur Ansible de création de VM** (avec le référent automatisation, 24 h prévues, 30 h passées) : cron, génération des Vagrantfile, VM autoconfigurées ([ansible/](ansible/)).
- **Portail web** (avec le référent automatisation, 20 h prévues, 35 h passées) : rôles, demandes, validation, assignation, clés SSH ([portal/](portal/)).
- **DNS** : script d'installation de BIND9, écrit avec le référent automatisation.

## Licence

Tous droits réservés (projet d'équipe, voir [LICENSE](LICENSE)). Les marques citées appartiennent à leurs propriétaires.
