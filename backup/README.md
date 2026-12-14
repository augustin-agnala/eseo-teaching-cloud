# Sauvegarde externalisée

Deux scripts du référent sauvegarde, repris et nettoyés (remote, chemins et URL en variables d'environnement, `set -euo pipefail`, messages sans émoticônes). La stratégie complète est résumée dans [docs/pra.md](../docs/pra.md).

| Script | Rôle |
|---|---|
| `sync_db_to_drive.sh` | envoie les dumps `.sql.gz` de la VM de sauvegarde vers Google Drive et garde les 10 plus récents |
| `sync_repo_to_drive.sh` | clone ou met à jour le dépôt du projet, en pousse une copie datée vers Google Drive, garde les 10 dernières |

```bash
rclone config                                   # créer le remote "gdrive" (jeton OAuth hors dépôt)
REPO_URL=https://git.lab.example/ops/tpaas.git ./sync_repo_to_drive.sh
LOCAL_DIR=/srv/backups/db ./sync_db_to_drive.sh
# cron, chaque nuit :
# 30 2 * * * /opt/tpaas/backup/sync_db_to_drive.sh >> /var/log/tpaas-backup.log 2>&1
```

Correction faite au passage : le message final de `sync_repo_to_drive.sh` annonçait 3 sauvegardes conservées alors que la boucle en garde 10.
