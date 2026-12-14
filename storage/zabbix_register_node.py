#!/usr/bin/env python3

# Script d'automatisation Zabbix pour supervision des nœuds GlusterFS
# Configure automatiquement les hôtes et templates pour la supervision d'un cluster GlusterFS

import os
import requests
import json
import sys
import time

# Configuration (version publiée : lue dans l'environnement)
ZABBIX_URL = os.environ.get("ZABBIX_URL", "http://zabbix.lab.example/zabbix/api_jsonrpc.php")
ZABBIX_USER = os.environ.get("ZABBIX_USER", "")
ZABBIX_PASSWORD = os.environ.get("ZABBIX_PASSWORD", "")

# Nœud GlusterFS à déclarer (GLUSTER_NODE_NAME et GLUSTER_NODE_IP)
HOST_INFO = {
    "name": os.environ.get("GLUSTER_NODE_NAME", "gluster-node1"),
    "ip": os.environ.get("GLUSTER_NODE_IP", "10.20.20.30"),
    "templates": ["Linux by Zabbix agent"],  # SSH Service retiré
    "groups": ["Linux servers", "GlusterFS nodes"]
}

class ZabbixAPI:
    def __init__(self, url, user, password):
        self.url = url
        self.user = user
        self.password = password
        self.auth_token = None
        self.api_version = None
        self.connect()

    def connect(self):
        # Authentification à l'API Zabbix
        auth_data = {
            "jsonrpc": "2.0",
            "method": "user.login",
            "params": {
                "username": self.user,
                "password": self.password
            },
            "id": 1
        }

        response = self.api_call(auth_data)
        if "result" in response:
            self.auth_token = response["result"]
            print("Connexion à Zabbix réussie")
            
            # Récupérer la version de l'API
            version_data = {
                "jsonrpc": "2.0",
                "method": "apiinfo.version",
                "params": [],
                "id": 2
            }
            
            version_response = self.api_call(version_data)
            self.api_version = version_response["result"]
            print(f"Version API Zabbix: {self.api_version}")
        else:
            print(f"Échec de connexion à Zabbix: {response.get('error', 'Erreur inconnue')}")
            sys.exit(1)

    def api_call(self, data):
        # Ajout du token d'authentification sauf pour user.authenticate et apiinfo.version
        if self.auth_token and data.get("method") not in ["user.authenticate", "apiinfo.version"]:
            data["auth"] = self.auth_token

        headers = {
            "Content-Type": "application/json-rpc"
        }

        try:
            response = requests.post(self.url, data=json.dumps(data), headers=headers)
            response.raise_for_status()
            return response.json()
        except requests.exceptions.RequestException as e:
            print(f"Erreur API: {e}")
            return {"error": str(e)}

    def get_hostgroup_id(self, group_name):
        # Récupère l'ID d'un groupe d'hôtes
        data = {
            "jsonrpc": "2.0",
            "method": "hostgroup.get",
            "params": {
                "filter": {
                    "name": group_name
                }
            },
            "auth": self.auth_token,
            "id": 3
        }

        response = self.api_call(data)
        if "result" in response and response["result"]:
            return response["result"][0]["groupid"]
        else:
            # Créer le groupe s'il n'existe pas
            create_data = {
                "jsonrpc": "2.0",
                "method": "hostgroup.create",
                "params": {
                    "name": group_name
                },
                "auth": self.auth_token,
                "id": 4
            }

            create_response = self.api_call(create_data)
            if "result" in create_response:
                return create_response["result"]["groupids"][0]
            else:
                print(f"Erreur lors de la création du groupe {group_name}: {create_response.get('error')}")
                return None

    def get_template_id(self, template_name):
        # Récupère l'ID d'un template
        data = {
            "jsonrpc": "2.0",
            "method": "template.get",
            "params": {
                "filter": {
                    "host": template_name
                }
            },
            "auth": self.auth_token,
            "id": 5
        }

        response = self.api_call(data)
        if "result" in response and response["result"]:
            return response["result"][0]["templateid"]
        else:
            print(f"Template non trouvé: {template_name}")
            return None

    def host_exists(self, host_name):
        # Vérifie si un hôte existe déjà
        data = {
            "jsonrpc": "2.0",
            "method": "host.get",
            "params": {
                "filter": {
                    "host": host_name
                }
            },
            "auth": self.auth_token,
            "id": 6
        }

        response = self.api_call(data)
        return "result" in response and response["result"]

    def create_host(self, host_info):
        # Vérifie si l'hôte existe déjà
        if self.host_exists(host_info["name"]):
            print(f"L'hôte {host_info['name']} existe déjà. Mise à jour...")
            return self.update_host(host_info)

        # Préparer les groupes et templates
        groups = []
        templates = []

        for group_name in host_info["groups"]:
            group_id = self.get_hostgroup_id(group_name)
            if group_id:
                groups.append({"groupid": group_id})

        for template_name in host_info["templates"]:
            template_id = self.get_template_id(template_name)
            if template_id:
                templates.append({"templateid": template_id})

        # Création de l'hôte
        data = {
            "jsonrpc": "2.0",
            "method": "host.create",
            "params": {
                "host": host_info["name"],
                "interfaces": [
                    {
                        "type": 1,  # Agent Zabbix
                        "main": 1,
                        "useip": 1,
                        "ip": host_info["ip"],
                        "dns": "",
                        "port": "10050"
                    }
                ],
                "groups": groups,
                "templates": templates
            },
            "auth": self.auth_token,
            "id": 7
        }

        response = self.api_call(data)
        if "result" in response:
            print(f"Hôte {host_info['name']} créé avec succès (ID: {response['result']['hostids'][0]})")
            return response["result"]["hostids"][0]
        else:
            print(f"Erreur lors de la création de l'hôte {host_info['name']}: {response.get('error')}")
            return None

    def update_host(self, host_info):
        # Récupérer l'ID de l'hôte
        host_data = {
            "jsonrpc": "2.0",
            "method": "host.get",
            "params": {
                "filter": {
                    "host": host_info["name"]
                }
            },
            "auth": self.auth_token,
            "id": 8
        }

        host_response = self.api_call(host_data)
        if not host_response["result"]:
            print(f"Hôte {host_info['name']} non trouvé pour mise à jour")
            return None

        host_id = host_response["result"][0]["hostid"]

        # Préparer les groupes et templates
        groups = []
        templates = []

        for group_name in host_info["groups"]:
            group_id = self.get_hostgroup_id(group_name)
            if group_id:
                groups.append({"groupid": group_id})

        for template_name in host_info["templates"]:
            template_id = self.get_template_id(template_name)
            if template_id:
                templates.append({"templateid": template_id})

        # Mise à jour de l'hôte
        data = {
            "jsonrpc": "2.0",
            "method": "host.update",
            "params": {
                "hostid": host_id,
                "interfaces": [
                    {
                        "type": 1,  # Agent Zabbix
                        "main": 1,
                        "useip": 1,
                        "ip": host_info["ip"],
                        "dns": "",
                        "port": "10050"
                    }
                ],
                "groups": groups,
                "templates": templates
            },
            "auth": self.auth_token,
            "id": 9
        }

        response = self.api_call(data)
        if "result" in response:
            print(f"Hôte {host_info['name']} mis à jour avec succès")
            return host_id
        else:
            print(f"Erreur lors de la mise à jour de l'hôte {host_info['name']}: {response.get('error')}")
            return None

    def create_gluster_triggers(self, host_name):
        """Crée les triggers spécifiques pour la supervision GlusterFS"""
        
        # Trigger pour l'espace disque critique (< 10%)
        self.create_disk_trigger(host_name)
        
        # Trigger pour la RAM critique (> 90%)
        self.create_memory_trigger(host_name)
        
        # Trigger pour la charge système élevée
        self.create_load_trigger(host_name)
        
        # Trigger pour les services GlusterFS
        self.create_gluster_service_trigger(host_name)
        
        # Trigger pour les volumes GlusterFS
        self.create_gluster_volume_trigger(host_name)

    def create_disk_trigger(self, host_name):
        # Trigger pour l'espace disque critique
        data = {
            "jsonrpc": "2.0",
            "method": "trigger.create",
            "params": {
                "description": f"GlusterFS: Espace disque critique sur {host_name}",
                "expression": f"{{{host_name}:vfs.fs.size[/,pfree].last()}} < 10",
                "priority": 4,  # High
                "status": 0
            },
            "auth": self.auth_token,
            "id": 11
        }

        response = self.api_call(data)
        if "result" in response:
            print(f"Trigger espace disque créé pour {host_name}")
        else:
            print(f"Erreur trigger espace disque pour {host_name}: {response.get('error')}")

    def create_memory_trigger(self, host_name):
        # Trigger pour l'utilisation mémoire critique
        data = {
            "jsonrpc": "2.0",
            "method": "trigger.create",
            "params": {
                "description": f"GlusterFS: Utilisation mémoire critique sur {host_name}",
                "expression": f"{{{host_name}:vm.memory.util.last()}} > 90",
                "priority": 3,  # Average
                "status": 0
            },
            "auth": self.auth_token,
            "id": 12
        }

        response = self.api_call(data)
        if "result" in response:
            print(f"Trigger mémoire créé pour {host_name}")
        else:
            print(f"Erreur trigger mémoire pour {host_name}: {response.get('error')}")

    def create_load_trigger(self, host_name):
        # Trigger pour la charge système élevée
        data = {
            "jsonrpc": "2.0",
            "method": "trigger.create",
            "params": {
                "description": f"GlusterFS: Charge système élevée sur {host_name}",
                "expression": f"{{{host_name}:system.cpu.load[percpu,avg5].last()}} > 2",
                "priority": 2,  # Warning
                "status": 0
            },
            "auth": self.auth_token,
            "id": 13
        }

        response = self.api_call(data)
        if "result" in response:
            print(f"Trigger charge système créé pour {host_name}")
        else:
            print(f"Erreur trigger charge pour {host_name}: {response.get('error')}")

    def create_gluster_service_trigger(self, host_name):
        # Trigger pour le service GlusterFS
        data = {
            "jsonrpc": "2.0",
            "method": "trigger.create",
            "params": {
                "description": f"GlusterFS: Service glusterd arrêté sur {host_name}",
                "expression": f"{{{host_name}:gluster.service.status.last()}} = 0",
                "priority": 5,  # Disaster
                "status": 0
            },
            "auth": self.auth_token,
            "id": 14
        }

        response = self.api_call(data)
        if "result" in response:
            print(f"Trigger service GlusterFS créé pour {host_name}")
        else:
            print(f"Erreur trigger service GlusterFS pour {host_name}: {response.get('error')}")

    def create_gluster_volume_trigger(self, host_name):
        # Trigger pour l'état des volumes GlusterFS
        data = {
            "jsonrpc": "2.0",
            "method": "trigger.create",
            "params": {
                "description": f"GlusterFS: Volume en erreur sur {host_name}",
                "expression": f"{{{host_name}:gluster.volume.status.last()}} = 0",
                "priority": 4,  # High
                "status": 0
            },
            "auth": self.auth_token,
            "id": 15
        }

        response = self.api_call(data)
        if "result" in response:
            print(f"Trigger volume GlusterFS créé pour {host_name}")
        else:
            print(f"Erreur trigger volume GlusterFS pour {host_name}: {response.get('error')}")

    def logout(self):
        # Déconnexion de l'API
        if self.auth_token:
            data = {
                "jsonrpc": "2.0",
                "method": "user.logout",
                "params": [],
                "auth": self.auth_token,
                "id": 16
            }

            self.api_call(data)
            print("Déconnexion de l'API Zabbix")
            self.auth_token = None

def main():
    print("Démarrage de la configuration automatique de Zabbix pour nœud GlusterFS...")
    print(f"Configuration du nœud: {HOST_INFO['name']} ({HOST_INFO['ip']})")
    
    # Création de l'objet API
    zabbix = ZabbixAPI(ZABBIX_URL, ZABBIX_USER, ZABBIX_PASSWORD)

    try:
        # Création/mise à jour de l'hôte
        print(f"\nConfiguration de l'hôte {HOST_INFO['name']}...")
        host_id = zabbix.create_host(HOST_INFO)
        
        if host_id:
            # Création des triggers spécifiques GlusterFS
            print(f"Création des triggers GlusterFS pour {HOST_INFO['name']}...")
            zabbix.create_gluster_triggers(HOST_INFO["name"])
            print(f"Configuration de {HOST_INFO['name']} terminée avec succès!")
        else:
            print(f"Échec de la configuration pour {HOST_INFO['name']}")

        print("\nConfiguration automatique terminée!")

    finally:
        # Déconnexion de l'API
        zabbix.logout()

if __name__ == "__main__":
    main()
