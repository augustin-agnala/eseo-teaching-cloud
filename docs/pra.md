# PRA et stratégie de sauvegarde : résumé

## Ce qui est sauvegardé, où, et combien de temps

| Élément | Contenu |
|---|---|
| Bases MariaDB | forge Git et portail : dump quotidien compressé (`.sql.gz`) |
| Dépôt du projet | code, configurations, procédures : copie datée quotidienne |
| Configurations | OPNsense (export XML), routeur, switch, services (Nginx/Apache, PHP, BIND9, Zabbix) |
| Journaux | journaux système et applicatifs |

- **Fréquence** : sauvegarde complète quotidienne, jugée suffisante vu le volume ; passage à l'incrémental prévu si le volume grossit.
- **Deux emplacements** : une VM de sauvegarde locale dans le VLAN base de données, et Google Drive via `rclone`.
- **Rétention** : 10 versions en local et 10 sur Google Drive, rotation par script (voir [backup/](../backup/)).
- **Chiffrement** : `openssl enc -aes-256-cbc -salt -pbkdf2` avant l'envoi, mot de passe fourni par variable d'environnement.
- **Durée mesurée** : 30 à 40 secondes pour une sauvegarde complète (valeur notée dans la stratégie de sauvegarde).

## Objectifs de reprise par scénario

| Sinistre | Composants touchés | Criticité | RTO | RPO |
|---|---|---|---|---|
| Destruction totale de la salle | tout | critique | 5 h | 24 h |
| Panne du PC base de données | MariaDB, sauvegarde | critique | 30 min | sans objet |
| Panne du PC sécurité | OPNsense, accès réseau | critique | 20 min | sans objet |
| Panne du switch ou d'un VLAN | communication entre services | critique | 1 h | sans objet |
| Corruption de la base | données MariaDB | critique | 1 h | 24 h |
| Panne du PC web | portail, sites | modérée | 1 h | 24 h |
| Panne du PC admin | DNS, supervision | élevée | 2 h | 24 h |
| Panne d'un PC hébergeant des VM étudiantes | VM à la demande | faible | 24 h | 24 h |

Ces valeurs sont des **objectifs** fixés dans le PRA. Seule la restauration à partir de Google Drive et la bascule de la base ont été testées (fiches du 02/05/2025, voir [resultats-tests.md](resultats-tests.md)) ; le scénario de perte totale n'a pas été joué.

## Déroulé de reprise (extrait)

1. Détection par Zabbix, évaluation de la gravité en moins de 30 min, déclenchement du PRA en moins d'une heure.
2. Réinstallation par service, dans l'ordre réseau, pare-feu, DNS, base, web :
   - OPNsense : réinstallation puis import de la configuration XML ;
   - BIND9 : réinstallation, restauration des zones, contrôle avec `dig` ;
   - MariaDB : réinstallation, Galera, restauration, contrôle `wsrep_cluster_size`, reconnexion à HAProxy ;
   - web : Nginx, configuration restaurée, application récupérée depuis Git, test HTTP 200.
3. Communication : message type aux utilisateurs, point toutes les 2 h, rapport final sous 48 h.
