#!/bin/bash

# Chemin du script qui lance le playbook
RUN_SCRIPT="/usr/local/bin/run_vm_deploy.sh"

# Créer le script de lancement
cat << 'EOF' > $RUN_SCRIPT
#!/bin/bash
ansible-playbook /vagrant/playbooks/process_requests.yml >> /vagrant/log/ansible/vm_deployment_cron.log 2>&1
EOF

chmod +x $RUN_SCRIPT

# Ajouter la tâche cron (toutes les minutes)
CRON_JOB="* * * * * $RUN_SCRIPT"

# Installer la tâche cron pour root (ou un autre utilisateur, adapte si besoin)
(crontab -l 2>/dev/null | grep -Fv "$RUN_SCRIPT"; echo "$CRON_JOB") | crontab -
