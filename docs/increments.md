# Organisation du projet en incréments

Projet du semestre 8 (option Cloud, Systèmes et Sécurité), de février à juin 2025, groupe D de six étudiants. Une personne par domaine, plus un chef de projet :

| Rôle | Domaine |
|---|---|
| Chef de projet (moi) | coordination, planning, revues, suivi des coûts en heures ; mains dans le stockage partagé, le serveur Ansible et le portail à l'incrément 3 |
| Référent réseau | VLAN, plan d'adressage VLSM, routeur et switch Cisco, ACL |
| Référent sécurité | OPNsense (NAT/PAT, IDS/IPS), Wazuh, PSSI |
| Référent sauvegarde | stratégie de sauvegarde, externalisation, chiffrement, cluster Galera, PRA |
| Référent supervision | Zabbix, tableaux de bord, alertes, rapports |
| Référent automatisation | Vagrant, Ansible, DNS, création de VM à la demande |

## Déroulé

| Étape | Date | Contenu principal |
|---|---|---|
| Lancement | 18/02/2025 | prise en main du sujet et du matériel, choix des outils, installation de Gitea (forge du projet, hébergée sur Azure) |
| Incrément 1 | rendu le 01/04/2025 | infrastructure de base du cahier des charges initial (segmentation réseau, pare-feu, serveurs de services) ; le DNS reste à finaliser |
| Incrément 2 | rendu le 07/05/2025 | DNS finalisé, haute disponibilité de la base (Galera + HAProxy), IDS/IPS et Wazuh, publication des services par NAT, alertes, premier portail de demande de VM, test de charge Locust |
| Incrément 3 | rendu le 11/06/2025 | stockage partagé GlusterFS, serveur Ansible qui crée les VM à partir des demandes, portail complet (administrateur, professeur, étudiant), chiffrement des sauvegardes, sauvegarde de la base Zabbix, campagnes de tests Squash TM |

À chaque incrément : cahier des charges de l'incrément, liste des tâches avec coût estimé en heures, comptes rendus de réunion, puis planning effectif avec justification des écarts.

## Écarts relevés à l'incrément 3 (planning effectif)

| Tâche | Responsable | Prévu | Réel | Justification notée |
|---|---|---|---|---|
| Stockage partagé en cluster | chef de projet | 8 h | 20 h | VirtualBox se prête mal à la haute disponibilité des disques de VM |
| Serveur Ansible de création de VM | automatisation + chef de projet | 24 h | 30 h | problèmes de réseau et de poste personnel |
| Portail web de gestion des demandes | chef de projet + automatisation | 20 h | 35 h | (non renseignée) |
| Rapports hebdomadaires Zabbix | supervision | 16 h | 16 h | connexion entre le script de rapport et l'API Zabbix non aboutie |
| Test VRRP en conditions réelles | réseau | 6 h | 6 h | pas déployé faute de temps |
