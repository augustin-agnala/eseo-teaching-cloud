#!/bin/bash
# Externalisation du dépôt Git du projet (code, configurations, procédures)
# vers Google Drive avec rclone, en gardant les 10 dernières copies.
# Version publiée : URL du dépôt et nom du remote lus dans l'environnement.
set -euo pipefail

REPO_URL="${REPO_URL:?REPO_URL à définir (ex. https://git.lab.example/ops/tpaas.git)}"
CLONE_DIR="${CLONE_DIR:-$HOME/tpaas-repo}"
REMOTE_NAME="${RCLONE_REMOTE:-gdrive}"
REMOTE_PATH="${RCLONE_PATH:-TPaaS_Backup}"
KEEP=10
DATE=$(date +"%Y-%m-%d_%H-%M-%S")

if [ -d "$CLONE_DIR/.git" ]; then
    echo "Mise à jour du dépôt existant..."
    git -C "$CLONE_DIR" pull
else
    echo "Clonage du dépôt..."
    git clone "$REPO_URL" "$CLONE_DIR"
fi

echo "Envoi vers Google Drive..."
rclone copy "$CLONE_DIR" "$REMOTE_NAME:$REMOTE_PATH/$DATE" --progress

echo "Rétention : $KEEP sauvegardes au plus..."
COUNT=0
while read -r BACKUP; do
    COUNT=$((COUNT + 1))
    if [ "$COUNT" -gt "$KEEP" ]; then
        echo "Suppression de l'ancienne sauvegarde : $BACKUP"
        rclone purge "$REMOTE_NAME:$REMOTE_PATH/$BACKUP"
    fi
done < <(rclone lsf "$REMOTE_NAME:$REMOTE_PATH" --dirs-only | sort -r)

echo "Sauvegarde terminée ($DATE), $KEEP dernières copies conservées."
