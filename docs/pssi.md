# PSSI : résumé

Résumé de la politique de sécurité rédigée pour la plateforme (document d'origine : tableau d'évaluation, analyse des risques, contrôle de cohérence).

## Mesures et état à la fin du projet

| Domaine | Mesure | Objectif | Priorité | État noté |
|---|---|---|---|---|
| Authentification | mot de passe fort + double authentification | protéger l'accès aux systèmes sensibles (ISO 27001 A.9.2.1) | haute | à faire |
| Sauvegarde | sauvegarde quotidienne automatique, externalisée et chiffrée | reprise après incident | haute | en cours |
| Journalisation | centralisation des journaux (Syslog distant, Wazuh), conservation 3 mois, accès restreint | détection et analyse | moyenne | fait |
| Réseau | segmentation en VLAN et filtrage inter-VLAN selon une matrice de flux | limiter la propagation d'une attaque | haute | fait |
| Supervision | alertes sur les pannes et les seuils (le document cite Prometheus et Grafana ; la plateforme a en fait utilisé Zabbix) | détection proactive | moyenne | fait |
| Mises à jour | automatisation par Ansible, revue manuelle mensuelle | corriger les vulnérabilités connues | haute | fait |

La double authentification est restée à faire : je le note tel quel plutôt que de l'arrondir.

## Risques identifiés par zone

| Zone | Risque principal |
|---|---|
| VLAN des VM étudiantes | accès non autorisé par rebond ou mauvaise isolation |
| Base de données | compromission par injection ou attaque réseau directe |
| Services publiés (DMZ) | exposition aux scans, au déni de service et à la force brute |
| Administration réseau | usurpation d'identité, élévation de privilège |
| Pare-feu OPNsense | erreur de configuration, saturation (journaux trop volumineux) |
| Journalisation | perte de traces, audit oublié |
| Supervision | incident non détecté, déclencheur mal réglé |

## Mesures techniques en place côté pare-feu

- OPNsense entre le réseau de l'école et le réseau interne, publication des services par NAT/PAT sur des ports dédiés (supervision, journaux de sécurité, portail).
- Détection d'intrusion Suricata (règles Emerging Threats) sur les interfaces LAN, DMZ et WAN, passage en mode prévention préparé.
- Agent Zabbix sur OPNsense, journaux du pare-feu, de l'IDS et des systèmes centralisés dans Wazuh.
- Alias d'adresses et de ports pour garder des règles lisibles, refus explicite de tout flux non autorisé.
