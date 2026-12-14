#!/bin/bash
# Envoi des dumps MariaDB compressés (.sql.gz) vers Google Drive avec rclone,
# puis rétention des 10 fichiers les plus récents.
set -euo pipefail

LOCAL_DIR="${LOCAL_DIR:-/srv/backups/db}"
REMOTE_NAME="${RCLONE_REMOTE:-gdrive}"
REMOTE_PATH="${RCLONE_PATH:-BDD_backups}"
KEEP=10

if [ ! -d "$LOCAL_DIR" ]; then
    echo "Le dossier $LOCAL_DIR n'existe pas." >&2
    exit 1
fi

echo "Envoi des fichiers .sql.gz vers Google Drive..."
rclone copy "$LOCAL_DIR" "$REMOTE_NAME:$REMOTE_PATH" --include "*.sql.gz" --progress

rclone lsf "$REMOTE_NAME:$REMOTE_PATH" --files-only | grep '\.sql\.gz$' | sort -r | tail -n +$((KEEP + 1)) |
while read -r old_file; do
    echo "Suppression de l'ancien fichier : $old_file"
    rclone delete "$REMOTE_NAME:$REMOTE_PATH/$old_file"
done

echo "Rétention appliquée. Synchronisation terminée."
