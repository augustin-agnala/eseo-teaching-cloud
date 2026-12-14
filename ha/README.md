# Chaîne HA de la base : HAProxy + MariaDB Galera

Trois nœuds MariaDB en Galera (réplication synchrone multi-maître) et un HAProxy en TCP sur le port 3306 qui répartit les connexions en round-robin et retire un nœud après trois contrôles échoués (`inter 3s fall 3 rise 2`). Le portail se connecte à HAProxy, pas directement à un nœud.

| Machine | Adresse (fictive) | Rôle |
|---|---|---|
| galera1 | 10.20.10.30 | MariaDB + Galera, amorçage du cluster (`galera_new_cluster`) |
| galera2 | 10.20.10.31 | MariaDB + Galera |
| galera3 | 10.20.10.32 | MariaDB + Galera |
| haproxy | 10.20.10.34 | point d'entrée 3306, statistiques sur 8404 |

## Mise en place

```bash
# galera1
sudo systemctl stop mariadb && sudo galera_new_cluster
mysql -e "SHOW STATUS LIKE 'wsrep_cluster_size';"   # 1, puis 3 quand les autres ont rejoint
# galera2, galera3 (même fichier, adresse et nom adaptés)
sudo systemctl restart mariadb
# haproxy
export HAPROXY_STATS_PASSWORD='<a-remplir>'   # ou Environment= dans l'unité systemd
sudo haproxy -c -f /etc/haproxy/haproxy.cfg && sudo systemctl restart haproxy
```

## Ce qui a été corrigé pour la publication

Les fichiers archivés du projet contenaient des erreurs de recopie, corrigées ici :

| Fichier | Archive | Version publiée |
|---|---|---|
| `60-galera.cnf` | `wsrep_provider = usrlibgaleralibgalera_smm.so` (barres obliques perdues) | `/usr/lib/galera/libgalera_smm.so` |
| `60-galera.cnf` | `wsrep_node_address` contenant un motif de sous-réseau avec `%` (pas une adresse) | adresse du nœud |
| `60-galera.cnf` | `log_error = varlogmysqlerror-galera.log` | `/var/log/mysql/error-galera.log` |
| `haproxy.cfg` | trois nœuds dans trois sous-réseaux différents, alors que la procédure les place tous dans le VLAN base de données | trois nœuds dans le VLAN base de données |
| `haproxy.cfg` | `stats auth admin:password` en clair | mot de passe lu dans l'environnement |

## Ce qui a été vérifié, et ce qui ne l'a pas été

Le test fonctionnel de bascule est consigné dans la fiche de test du référent sauvegarde, datée du 02/05/2025, avec le statut « Pass » à chaque étape :

| Étape | Attendu | Résultat noté |
|---|---|---|
| arrêt d'un nœud MariaDB | les autres nœuds ne sont pas affectés | conforme |
| redémarrage du nœud | le nœud réintègre le cluster | conforme |
| page de statistiques HAProxy | état des nœuds visible | conforme |

La fiche ne contient ni capture ni mesure de durée de bascule. **Aucun test de charge n'a visé cette chaîne** : le test Locust du 07/05/2025 portait sur le portail web (voir [docs/resultats-tests.md](../docs/resultats-tests.md)).
