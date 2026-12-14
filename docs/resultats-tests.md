# Résultats de tests

Tous les chiffres ci-dessous viennent des rapports archivés du projet (rapport HTML de Locust, exports de Squash TM, fiches de test, rapport iperf3). Rien n'a été relancé pour cette publication.

## Test de charge Locust du portail (07/05/2025, incrément 2)

- **Cible** : le portail PHP, publié par OPNsense (redirection de port) vers le serveur LAMP. Aucun répartiteur devant les serveurs web n'apparaît dans les configurations archivées ; la chaîne HAProxy + Galera n'était pas la cible.
- **Scénario** (`locustfile_adapted.py`) : 80 % de professeurs (consultation et dépôt de demandes de VM), 20 % d'administrateurs (tableau de bord, liste des demandes, traitement d'une demande en attente).
- **Charge** : montée jusqu'à 1 000 utilisateurs simultanés en environ une minute, puis palier ; durée totale 6 min 36 s.

![Graphiques Locust du 07/05/2025](images/locust-2025-05-07.png)

| Mesure (toutes requêtes) | Valeur |
|---|---|
| Requêtes | 4 554 |
| Échecs | 596 (13,1 %) |
| Débit moyen | 11,5 requêtes/s (pic à 51,8) |
| Temps de réponse médian | 27 s |
| 95e centile | 117 s |
| 99e centile | 153 s |
| Maximum | 241 s |

563 des 596 échecs portent sur `/login.php` (« Remote end closed connection without response ») : sous cette charge, le serveur coupait les connexions dès l'authentification.

**Lecture** : le serveur web du portail, une VM VirtualBox, ne tient pas 1 000 utilisateurs simultanés ; le temps de réponse médian dépasse déjà 10 s pendant la montée en charge, avant le palier de 1 000. Le test a servi à le constater, pas à valider un dimensionnement. La suite logique (plusieurs serveurs web derrière un répartiteur, sessions partagées, puis nouveau test) n'a pas été faite dans le temps du projet.

## Débit réseau OPNsense vers Zabbix (iperf3, incrément 2)

| Test | Résultat noté |
|---|---|
| 1 flux TCP, 60 s | 90 à 95 Mbit/s, débit stable, quelques retransmissions (2 à 182 par intervalle) |
| 4 flux TCP parallèles | 94 à 95 Mbit/s au total, 20 à 38 Mbit/s par flux |

Le matériel du projet était raccordé en 100 Mbit/s ; le débit mesuré en est proche.

## Fiches de test sauvegarde et haute disponibilité (02/05/2025)

| Fiche | Étapes | Statut noté |
|---|---|---|
| Bascule du cluster Galera | arrêt d'un nœud, retour du nœud dans le cluster, état dans HAProxy | Pass |
| Externalisation et restauration | envoi du dépôt vers Google Drive avec rclone, récupération sélective de dossiers en local | Pass |

## Campagnes Squash TM (fin d'incrément 3)

| Campagne | Date | Cas exécutés | Résultat |
|---|---|---|---|
| Automatisation | 10/06/2025 | 34 | 34 succès |
| Réseau | 10/06/2025 | 35 | 35 succès |
| Sécurité | 10/06/2025 | 26 | 26 succès |
| Supervision | 10/06/2025 | 9 | 9 succès |
| Portail (récits utilisateur) | 11/06/2025 | 53 | 47 succès (89 %), 3 échecs, 2 non exécutés, 1 en cours |

Ces campagnes sont des tests manuels écrits et exécutés par l'équipe elle-même.
