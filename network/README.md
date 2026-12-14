# Réseau : VLAN, routage inter-VLAN, ACL

Configurations Cisco de l'incrément 3 (scripts à coller en console), nettoyées : adresses ramenées sur le plan fictif `10.20.0.0/16`, secrets, communautés SNMP et noms de domaine remplacés par des marqueurs, noms de postes rendus anonymes.

| Fichier | Équipement | Contenu |
|---|---|---|
| `switch.ios` | switch Catalyst | VLAN 10/20/30/40, trunks vers les serveurs physiques multi-rôles, ports d'accès, SSH v2, SNMP |
| `router-dmz.ios` | routeur Cisco (router-on-a-stick) | sous-interfaces 802.1Q, DHCP par VLAN avec le DNS interne, route par défaut vers OPNsense, ACL étendues par VLAN, SNMP vers Zabbix |

## Plan d'adressage (fictif, même découpage VLSM que le projet)

| VLAN | Nom | Réseau | Usage |
|---|---|---|---|
| 10 | Web | 10.20.0.0/22 | serveurs web, portail |
| 20 | Database | 10.20.10.0/26 | cluster MariaDB Galera, HAProxy, sauvegarde locale |
| 30 | Admin | 10.20.20.0/26 | DNS (BIND9), Zabbix, serveur Ansible, nœuds GlusterFS, administration du switch |
| 40 | UsersVms | 10.20.32.0/22 | VM créées à la demande pour les TP |
| (lien) | DMZ | 10.20.50.0/29 | routeur `.1` vers OPNsense `.3` |
| (WAN) | réseau de la salle | 203.0.113.0/24 | sortie vers le réseau de l'école |

## Règles de filtrage (extrait de la matrice de flux)

- VLAN Admin vers tout : autorisé (administration, supervision).
- Web vers Database : TCP 3306 uniquement, plus les ports du stockage partagé.
- Database vers Web : pas de connexion MariaDB à l'initiative de la base ; seuls ICMP et les ports du stockage partagé passent.
- Tous les VLAN vers le DNS interne (UDP 53) et vers OPNsense.
- Zabbix vers routeur et switch : SNMP (UDP 161) ; tout autre accès SNMP refusé.
- Refus par défaut avec journalisation (`deny ip any any log`).

## Limites connues

Le script du routeur archivé mélange deux états du plan : les sous-interfaces définissent un VLAN 40 « UsersVms » en `/22`, alors que les ACL `PC4_ACL` et `PC5_ACL` visent encore les anciens réseaux PC4/PC5 en `/27` et une sous-interface `.50` qui n'est plus créée. Il est publié tel quel, avec cette remarque. La redondance de routeurs en VRRP a été préparée (scripts maître/secours) mais n'a pas été déployée faute de temps ; ces scripts ne sont pas repris ici.
