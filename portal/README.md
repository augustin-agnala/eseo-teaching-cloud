# Portail de demande de VM

PHP (sans framework) et MariaDB, Bootstrap 5 pour l'interface. Trois rôles :

| Rôle | Ce qu'il fait |
|---|---|
| Administrateur | utilisateurs, cours, types de VM, catalogue de services, validation des demandes, suivi et arrêt des VM, demandes de suppression |
| Professeur | demande de VM pour un cours (nombre, type, services à installer), suivi, assignation des VM aux étudiants |
| Étudiant | ses VM, leur état, téléchargement de sa clé SSH, demande de suppression |

Une demande validée produit un fichier `vm_config_request_<id>.json` (VM, adresses, ressources, services) dans `JSON_CONFIGS_PATH`, que le serveur Ansible traite ([../ansible/](../ansible/)). Le schéma de la base et les données de départ sont dans `bdd/projetbd.sql`, décrits dans `bdd/database_config_doc.md`.

## Configuration

Tout passe par des variables d'environnement, listées dans [.env.example](.env.example) ; aucune valeur réelle n'est dans le dépôt. Premier administrateur :

```bash
ADMIN_USERNAME=admin ADMIN_EMAIL=admin@example.com ADMIN_PASSWORD='<a-remplir>' php add_admin.php
```

## Limites connues

Code d'école, jamais audité. Les mots de passe sont hachés (`password_hash`) et les requêtes qui reçoivent des saisies utilisent des requêtes préparées, mais il n'y a ni jeton CSRF ni limitation des tentatives de connexion. À traiter avant tout usage réel.
