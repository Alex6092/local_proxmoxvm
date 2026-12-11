# local_proxmoxvm — VM Proxmox par utilisateur Moodle

Plugin Moodle (`local`) qui provisionne une machine virtuelle Proxmox par étudiant
et lui en donne le contrôle. Développé pour **Moodle 5.2+** et **Proxmox VE 6.4+**.

> État : **M1 + M2 + M3 complets** (v0.8.0). Provisionnement par cohorte (clone lié,
> nœud le moins chargé, async), espace utilisateur (icône navbar, statut/IP/SSH/mot de
> passe, allumage/arrêt/redémarrage, snapshots, réinitialisation à l'état initial),
> console noVNC intégrée, mot de passe unique chiffré par VM, interrupteur d'accès par
> cohorte, **VM de cours** ouvertes pendant les heures de cours, **vérification des TP**
> (inspection des VM de cours pour la Correction IA) et **préparation des VM** par un script
> de l'enseignant.

## Ce que fait le M1

- Quand un utilisateur est **ajouté à une cohorte** déclencheuse → une VM est créée
  en **clone lié** d'un template, sur le **nœud le moins chargé** (par RAM libre).
- Quand il est **retiré de toutes** les cohortes déclencheuses, ou que le **compte est
  supprimé** → la VM est **arrêtée puis supprimée**.
- Création/suppression **asynchrones** (tâches adhoc) : l'ajout en cohorte n'est jamais
  bloqué par Proxmox.
- **Cluster plein** → la demande reste en file (réessais automatiques) et les
  enseignants reçoivent une **notification Moodle**.
- Tâche planifiée (toutes les 5 min) qui rafraîchit **statut + IP** (via guest agent).

## Prérequis côté Proxmox

### 1. Templates cloud-init (un par nœud)

Chaque nœud pouvant héberger des VM a besoin de **son propre** template (les clones liés ne
changent pas de nœud), idéalement **cloud-init** (pour l'IP en DHCP et le mot de passe unique
par VM). Recette à partir d'une image cloud officielle :

```bash
# Sur le nœud : récupérer une image cloud (cloud-init déjà inclus)
cd /var/lib/vz/template
wget https://cloud.debian.org/images/cloud/bookworm/latest/debian-12-genericcloud-amd64.qcow2

# (recommandé) installer le guest agent + autoriser le SSH par mot de passe DANS l'image
apt install -y libguestfs-tools
virt-customize -a debian-12-genericcloud-amd64.qcow2 \
  --install qemu-guest-agent \
  --run-command 'sed -i "s/^#\?PasswordAuthentication.*/PasswordAuthentication yes/" /etc/ssh/sshd_config'

# Assembler la VM (VMID libre, ex. 9000)
qm create 9000 --name debian12-ci --memory 1024 --cores 1 \
  --net0 virtio,bridge=vmbr0 --ostype l26 --agent enabled=1 --scsihw virtio-scsi-pci
qm importdisk 9000 debian-12-genericcloud-amd64.qcow2 local-lvm
qm set 9000 --scsi0 local-lvm:vm-9000-disk-0
qm set 9000 --boot order=scsi0       # commande séparée : le disque doit exister AVANT le boot order
qm set 9000 --ide2 local-lvm:cloudinit
qm set 9000 --ciuser debian          # PAS de --cipassword : le plugin le pose par VM
qm set 9000 --ipconfig0 ip=dhcp      # IP en DHCP, remontée ensuite par le guest agent
```

Puis **deux cas selon la taille de disque voulue** :

**A. La taille native de l'image suffit (~3 Go) — le plus simple** : convertir directement,
sans démarrer.
```bash
qm template 9000
```

**B. Tu veux un disque plus grand (ex. 10 Go)** : redimensionner **PUIS démarrer une fois**
pour que cloud-init agrandisse la partition et répare la table GPT, puis réinitialiser
cloud-init, puis convertir.
```bash
qm resize 9000 scsi0 10G
qm start 9000
sleep 60                                              # cloud-init agrandit/répare le disque
qm guest exec 9000 -- cloud-init clean --logs         # remet cloud-init à zéro
qm guest exec 9000 -- truncate -s 0 /etc/machine-id   # machine-id vide → unique par clone
qm guest exec 9000 -- rm -f /var/lib/dbus/machine-id
qm shutdown 9000 --timeout 60
qm template 9000
```

> ⚠️ **Ne JAMAIS faire `qm resize` puis `qm template` sans démarrer entre les deux.** Le disque
> se retrouve agrandi mais avec une **table GPT incohérente** (header de secours resté à
> l'ancienne taille — `GPT: Alternate GPT header not at the end of the disk`). Les clones
> héritent de ce GPT cassé et **paniquent au boot de façon intermittente**
> (`Attempted to kill init!`). Le démarrage + `cloud-init clean` produit un disque propre.
>
> ⚠️ **Si tu démarres le template, vide `/etc/machine-id` avant de le convertir** (ligne
> `truncate` ci-dessus). Sinon tous les clones héritent du **même machine-id**, et comme
> systemd l'utilise comme identifiant client DHCP, ils obtiennent **tous la même IP** — même
> avec des adresses MAC différentes. (Le cas A, sans démarrage, n'a pas ce souci.)

**À retenir :**
- `qemu-guest-agent` installé + `--agent enabled=1` → remontée de l'IP et arrêts propres.
- Stockage **LVM-Thin** (ou autre compatible **clones liés**).
- `--ciuser` doit correspondre au réglage *Nom d'utilisateur SSH* du plugin (ex. `debian`).
- **Vérifier un template avant de s'en servir** : clone-le une fois en VM normale, démarre-la
  3-4 fois → aucun kernel panic.
- Mets le VMID du template dans le mapping du plugin pour ce nœud (`proxmox5|9000|local-lvm`).
- Pour **réparer un template existant** sans repartir de zéro : reconstruis-en un avec un
  **nouveau VMID** (la recette ci-dessus) et pointe le mapping dessus — inutile de toucher au
  template cassé (Proxmox refuse de le supprimer tant qu'il a des clones liés).

### 2. Utilisateur et jeton d'API (moindre privilège)

Sur le nœud principal :

```bash
# Rôle au moindre privilège
# - Proxmox VE 8 et avant : l'agent invité (IP, vérification des TP) relève de VM.Monitor
pveum role add MoodleVM -privs "VM.Allocate VM.Clone VM.Config.Disk VM.Config.CPU \
  VM.Config.Memory VM.Config.Network VM.Config.Options VM.Config.Cloudinit \
  VM.PowerMgmt VM.Snapshot VM.Audit VM.Console VM.Monitor Datastore.AllocateSpace \
  Datastore.Audit Sys.Audit"
# - Proxmox VE 9 : VM.Monitor n'existe plus, remplacé par les privilèges VM.GuestAgent.*
pveum role add MoodleVM -privs "VM.Allocate VM.Clone VM.Config.Disk VM.Config.CPU \
  VM.Config.Memory VM.Config.Network VM.Config.Options VM.Config.Cloudinit \
  VM.PowerMgmt VM.Snapshot VM.Audit VM.Console VM.GuestAgent.Audit \
  VM.GuestAgent.Unrestricted Datastore.AllocateSpace Datastore.Audit Sys.Audit"
# Rôle déjà créé : ajoutez seulement le privilège manquant, par exemple
#   pveum role modify MoodleVM -append 1 -privs "VM.Monitor"

# Utilisateur dédié
pveum user add moodle@pve

# Attribution du rôle (sur / ; vous pouvez restreindre à un pool dédié)
pveum acl modify / -user moodle@pve -role MoodleVM

# Jeton SANS séparation de privilèges (hérite des droits de l'utilisateur)
pveum user token add moodle@pve moodle --privsep 0
```

La dernière commande affiche :
- **full-tokenid** : `moodle@pve!moodle` → à mettre dans *Identifiant du jeton d'API*.
- **value** : l'UUID secret → à mettre dans *Secret du jeton d'API* (affiché **une seule fois**).

> Pour cloisonner davantage : créez un pool (ex. `students`), placez-y templates et VM,
> et faites `pveum acl modify /pool/students -user moodle@pve -role MoodleVM`
> (gardez `Sys.Audit` sur `/nodes` pour la sélection de nœud).

## Installation du plugin

1. Copiez le dossier `local/proxmoxvm` dans le webroot de votre Moodle :
   `…/moodle/public/local/proxmoxvm` (Moodle 5.2 utilise le répertoire `public/`).
2. Connecté en admin, allez dans **Administration du site → Notifications** pour lancer
   l'installation (création de la table `local_proxmoxvm`).
3. Configurez : **Administration du site → Plugins → Plugins locaux → Proxmox VM**.

## Configuration

| Réglage | Exemple |
|---|---|
| Hôte Proxmox | `172.29.255.1` |
| Port de l'API | `8006` |
| Identifiant du jeton d'API | `moodle@pve!moodle` |
| Secret du jeton d'API | *(l'UUID)* |
| Vérifier le certificat TLS | décoché si certificat auto-signé |
| Nœuds et templates | une ligne par nœud (voir ci-dessous) |
| Cœurs vCPU / RAM (Mo) | `1` / `1024` |
| Démarrer la VM après création | coché |
| Cohortes de provisionnement | sélectionnez vos cohortes-classes |

**Format « Nœuds et templates »** — `nœud|vmidtemplate|stockage` :

```
pve-node1|9000|local-lvm
pve-node2|9001|local-lvm
```

## Tester le M1 (sans interface)

1. Créez une cohorte de test et cochez-la dans les réglages du plugin.
2. Ajoutez un utilisateur de test à cette cohorte.
3. Exécutez le cron (ou directement le runner de tâches adhoc) depuis la racine Moodle :
   ```bash
   php admin/cli/cron.php
   # ou, pour ne traiter que les tâches adhoc :
   php admin/cli/adhoc_task.php --execute
   ```
4. Vérifiez : la VM apparaît dans Proxmox ; en base, la ligne de `mdl_local_proxmoxvm`
   passe à `provisionstate = ready` avec `ipaddress` renseignée.
5. Retirez l'utilisateur de la cohorte, relancez le runner → la VM est supprimée et la
   ligne disparaît.

### Diagnostic

- Tâches adhoc en attente / en échec : **Administration du site → Serveur → Tâches →
  Tâches adhoc**. Un échec (ex. cluster plein) est réessayé avec back-off croissant.
- Logs d'erreur : activez le mode développeur pour voir les messages `debugging()` des
  observateurs.

## Dépannage

**Outil de diagnostic** — page web (admin) `/local/proxmoxvm/diagnose.php`, ou en CLI
`php public/local/proxmoxvm/cli/diagnose.php`. Elle teste la connexion, liste les nœuds vus
par le jeton avec leur RAM, et croise avec le mapping. Les tâches en échec sont visibles dans
*Administration du site → Serveur → Tâches → Tâches adhoc*.

**« Aucun nœud ne dispose d'assez de mémoire » alors qu'il reste de la RAM** — le jeton d'API
n'a pas le privilège **`Sys.Audit`**. Sans lui, Proxmox renvoie `mem`/`maxmem` à `0` pour les
nœuds et le sélecteur les croit pleins. Le diagnostic l'indique (« RAM à 0 sur tous les
nœuds »). Correctif : ajouter `Sys.Audit` au rôle et accorder le rôle **au jeton lui-même**
(cf. la section ACL plus haut — important si la séparation de privilèges du jeton est activée).

## Utilisation (M2 — espace utilisateur)

- **Icône dans la barre du haut** (à côté des notifications) → page **Ma machine virtuelle**
  (`/local/proxmoxvm/index.php`) : statut, IP, indication SSH, boutons Allumer / Éteindre /
  Redémarrer, et gestion des snapshots (créer sans RAM / restaurer / supprimer). Le statut
  s'actualise automatiquement (toutes les 20 s).
- **Page enseignant** *Gérer les VM* (`/local/proxmoxvm/manage.php`, capability
  `local/proxmoxvm:manage`) : liste de toutes les VM, suppression, et création d'une VM
  **supplémentaire** pour un étudiant des cohortes de provisionnement.
- Réglage **Nom d'utilisateur SSH** : affiche l'indication `ssh user@ip` sur la page.

### Interrupteur d'accès par cohorte (v0.5.0)

En tête de *Gérer les VM*, la section **Accès aux VM par cohorte** liste chaque cohorte de
provisionnement (membres, VM allumées / total, état) avec un bouton **Bloquer l'accès** /
**Rétablir l'accès**. Pratique pour éteindre les VM d'une classe en dehors des séances.

- **Bloquer** (après confirmation) : les membres ne voient plus que le nom de leur VM et un
  message d'accès fermé — plus d'IP, de mot de passe, de boutons, de snapshots ni de console
  (`console.php` refuse d'émettre un ticket VNC). Toutes leurs VM (automatiques et
  supplémentaires) sont éteintes en tâche de fond : arrêt ACPI, puis arrêt forcé par Proxmox
  après 60 s.
- **Pendant le blocage**, la tâche planifiée de synchronisation (toutes les 5 min) réarrête
  toute VM qui se serait rallumée (reboot d'un nœud avec `onboot`, allumage depuis Proxmox).
  Un étudiant ajouté à une cohorte bloquée reçoit sa VM, mais elle n'est pas démarrée.
- **Rétablir** : l'accès revient immédiatement ; les VM restent éteintes, les étudiants les
  rallument depuis leur page.
- Un étudiant est bloqué dès qu'**une** de ses cohortes de provisionnement est bloquée.
- Le blocage ne concerne que les VM **personnelles** (automatiques et supplémentaires) : les
  VM de cours suivent l'interrupteur de leur cours (voir ci-dessous).
- Comme les autres actions, l'extinction passe par le **cron Moodle** (tâches adhoc).

### VM de cours (v0.6.0)

Une **VM de cours** est une VM supplémentaire par élève, propre à un cours et distincte de sa
VM personnelle : typiquement celle des **TP évalués**, ouverte seulement pendant les séances.
Tout se règle dans le cours : menu **Plus → VM du cours** (`/local/proxmoxvm/course.php?id=…`,
capability `local/proxmoxvm:managecourse`, enseignants éditeurs et gestionnaires par défaut).

- **Qui reçoit une VM** : les inscrits actifs ayant `local/proxmoxvm:coursevm` dans le cours
  (rôle étudiant par défaut ; pas les enseignants ni un admin inscrit comme enseignant). Les VM
  sont créées à l'activation (**Activer les VM du cours**), puis à chaque inscription ;
  supprimées à la désinscription, à la désactivation et à la suppression du cours. La tâche
  de synchronisation (5 min) recrée les VM manquantes : supprimer la VM d'un élève depuis
  *Gérer les VM* revient donc à la **recréer** à neuf.
- **Règle d'accès** : la VM de cours est accessible si l'**interrupteur du cours est ouvert ET**,
  quand le cours a des créneaux dans le plugin **Heures de cours** (`local_classhours`), si
  l'élève est **dans un de ses créneaux** (créneaux de ses groupes, vacances du site,
  ouvertures exceptionnelles et tolérance compris). L'interrupteur reste ouvert d'une séance à
  l'autre jusqu'à ce que l'enseignant le ferme. Sans `local_classhours` ou sans créneau,
  l'interrupteur seul décide. Pas de tiers-temps : l'accès se ferme à la fin du créneau + la
  tolérance.
- **Indépendante du blocage par cohorte** : une cohorte bloquée garde l'accès à ses VM de
  cours ouvertes. On peut donc couper toutes les autres VM et laisser la VM du TP évalué.
- **Automatismes** (tâche planifiée *Appliquer les règles d'accès aux VM*, **chaque minute**) :
  quand l'accès s'ouvre (début de créneau, interrupteur ouvert), les VM de cours **démarrent** ;
  quand il se ferme, elles sont **éteintes** (ACPI puis arrêt forcé après 60 s) et maintenues
  éteintes. Les VM de cours ne démarrent pas au boot d'un nœud (`onboot=0`).
- **Mode évaluation** (case à cocher, désactivé par défaut) : tant que la VM de cours d'un
  élève est ouverte, **toutes ses autres VM** sont fermées et éteintes ; elles se rouvrent à la
  fermeture de la VM de cours (éteintes, l'élève les rallume). Évite aussi de faire tourner
  VM personnelle et VM de cours en même temps (RAM du cluster).
- **Côté élève** : la VM de cours apparaît dans *Ma machine virtuelle* avec le nom du cours.
  Fermée, elle n'affiche que son nom et la raison (« Prochaine ouverture : … ») ; ouverte, la
  page indique l'heure d'extinction automatique. Pas de snapshot ni de réinitialisation par
  l'élève (voir *Verrouillage des VM de cours*).
- **Gabarits** : par défaut, les gabarits globaux. Un administrateur (capability système
  `local/proxmoxvm:manage`) peut saisir des gabarits propres au cours, au même format
  `nœud|vmidgabarit|stockage` (pour une image de TP préparée). Ils ne valent que pour les VM
  créées ensuite.
- **Réinitialiser** une VM ou **toutes les VM** du cours les remet à leur snapshot `initial`
  (avant un nouveau TP évalué). **Désactiver** supprime définitivement toutes les VM du cours.
- **Vérification des TP** (v0.7.0) : voir la section dédiée plus bas.
- **Préparation des VM** (v0.8.0) : un script de l'enseignant exécuté en root dans toutes les
  VM du cours, avec instantané facultatif ; voir la section dédiée plus bas.

> ⚠️ **Cron chaque minute** obligatoire pour des démarrages/extinctions à l'heure. À
> l'ouverture d'une séance, toute la classe démarre en même temps : prévoir la RAM (une VM
> de cours par élève, en plus des VM personnelles allumées, sauf en mode évaluation).

> Les restaurations de snapshot s'exécutent en **tâche de fond** (arrêt → restauration →
> redémarrage) via le cron Moodle ; les autres actions sont immédiates.

### Verrouillage des VM de cours (v0.7.0)

Sur une VM de cours, l'élève garde **Allumer / Éteindre / Redémarrer** et la **console**
pendant ses créneaux, mais n'a **ni snapshots, ni restauration, ni réinitialisation** : le
bloc est masqué sur sa page et les actions sont refusées côté serveur. Le travail d'un TP
reste donc dans la VM jusqu'à sa correction, et un élève ne peut pas effacer ce qu'il a fait
(ou n'a pas fait) juste avant. Seul l'enseignant réinitialise, depuis la page du cours. Si la
vérification des TP est active et que la VM tourne, la trace est **capturée juste avant la
réinitialisation** (inspection « Avant réinitialisation »). Les VM personnelles ne changent pas.

### Vérification des TP (v0.7.0)

La **Correction IA** des devoirs (`assignfeedback_ai` 2.3.0 et plus) peut confronter le
rapport de TP d'un élève à sa **VM de cours** :

- **ce qui a été exécuté** : commandes tapées avec leur heure (kit de traçabilité et
  historiques du shell), `sudo`/`su`, paquets (`apt`), connexions SSH et console, services
  démarrés ou arrêtés, journal `fail2ban`, fichiers modifiés (`/etc`, `/root`, `/home`,
  `/opt`, `/srv`, `/var/www`), indices d'altération (historique désactivé ou vers
  `/dev/null`, kit absent, journal non persistant) ;
- **l'état réel de la VM** : des **vérifications propres à chaque devoir** (service actif,
  port en écoute, configuration effective, règles de pare-feu ou de routage…), écrites par
  l'enseignant dans le devoir et exécutées dans la VM.

**Fonctionnement.** Tout passe par l'**agent invité QEMU** (`agent/exec`), sans réseau ni SSH :
le pare-feu et le durcissement SSH faits par l'élève n'empêchent rien. Le script
`scripts/inspect.py` (Python 3, bibliothèque standard) est envoyé sur l'entrée de
`/usr/bin/python3` ; il lit la trace **avant** de lancer les vérifications, chacune par
`bash --noprofile --norc -c` avec un environnement propre, 15 s par commande, 90 s au total,
sorties plafonnées. Un devoir peut aussi fournir un **script d'analyse** complet (bash
multi-lignes, 16 000 octets au plus) : il passe en premier, avec 60 s et 32 Ko de sortie, hors
du budget des vérifications. L'inspection a lieu **à la remise** du devoir (état au moment du rendu) ;
la preuve est figée côté Correction IA et réutilisée en recorrection.

**VM éteinte : réveil pour correction.** Hors créneau, la VM est démarrée pour l'inspection
puis rééteinte. Pendant ce temps elle est **maintenue** (`holduntil`, 15 min au plus) : les
règles d'accès ne l'éteignent pas, mais l'**élève reste fermé** (page et console). Le réglage
*VM démarrées en même temps pour les inspections* (`maxwake`, 4 par défaut) limite la charge
du cluster ; les inspections suivantes attendent leur tour (statut « occupé », réessai
automatique). Si le créneau de l'élève s'ouvre pendant l'inspection, la VM reste allumée.

**Activation (par cours).** Page **VM du cours → Vérification des TP** : case *Autoriser
l'inspection des VM de cours pour la correction*. L'activation met en file l'installation du
**kit de traçabilité** dans les VM allumées ; les autres le reçoivent à leur prochain démarrage
(ou au bouton *Installer ou mettre à jour le kit*). La colonne **Inspections** du tableau mène
à la page `trace.php` d'un élève : journal des inspections, détail (chronologie,
vérifications, historiques, fichiers modifiés, points d'attention) et bouton *Inspecter
maintenant*. Les élèves voient un avertissement sur la page de leur VM.

**Prérequis.**
- Privilèges de l'agent invité sur le rôle du jeton (voir *Utilisateur et jeton d'API*) :
  `VM.Monitor` (PVE ≤ 8) ou `VM.GuestAgent.Audit` + `VM.GuestAgent.Unrestricted` (PVE 9).
  La page *Diagnostic* teste le ping de l'agent, l'exécution d'une commande et `python3` sur
  une VM allumée.
- Dans le gabarit : `qemu-guest-agent` actif et `python3` (présent sur les images cloud
  Debian/Ubuntu, cloud-init en dépend).
- Cron chaque minute (les inspections sont des tâches adhoc).

**Kit de traçabilité** (`scripts/tptrace.sh`, installé en `/etc/profile.d/zz-tptrace.sh` et
sourcé depuis `/etc/bash.bashrc` pour couvrir `sudo -i`, `sudo su` et les shells non-login) :
historique horodaté (`HISTTIMEFORMAT`), écrit à chaque commande (`history -a`), et chaque
commande journalisée dans le journal systemd (`logger -t tptrace`, avec utilisateur, tty et
répertoire), journal rendu persistant (`/var/log/journal`). Pour l'intégrer directement au
gabarit (évite l'installation au premier démarrage) :

```bash
virt-customize -a debian-12-genericcloud-amd64.qcow2 \
  --mkdir /var/log/journal \
  --upload /chemin/vers/moodle/local/proxmoxvm/scripts/tptrace.sh:/etc/profile.d/zz-tptrace.sh \
  --run-command 'chmod 644 /etc/profile.d/zz-tptrace.sh' \
  --run-command 'printf "\n# Lab traceability (Moodle, local_proxmoxvm).\n[ -r /etc/profile.d/zz-tptrace.sh ] && . /etc/profile.d/zz-tptrace.sh\n" >> /etc/bash.bashrc'
```

**Journal et données personnelles.** Chaque inspection est enregistrée dans
`local_proxmoxvm_trace` (motif, demandeur, période, statut, résultat compressé et son
empreinte SHA-256), conservée `traceretentiondays` jours (365 par défaut), exportée et
supprimée par l'API vie privée de Moodle.

**Limites.**
- Les élèves sont **root** dans leur VM : un élève déterminé peut falsifier la trace ou la
  sortie d'une commande. Le dispositif attrape le copier-coller du cours, les rapports
  générés par IA et les captures d'un camarade, et signale une trace vide face à un rapport
  complet ; c'est un **indice**, pas une preuve.
- Les vérifications s'exécutent **en root** dans les VM des élèves : préférez des commandes
  en **lecture seule** (`systemctl is-active`, `ss -tlnp`, `sshd -T`, `nft list ruleset`,
  `ip route`…). Seuls les cours où la case est cochée les exécutent, et chaque exécution est
  journalisée.
- Pendant un réveil (quelques minutes), la VM est joignable sur le réseau.
- Les tests menés depuis une autre machine (scan, connexion SSH) n'apparaissent
  qu'indirectement (échecs SSH, bannissements `fail2ban`).
- L'état vérifié est celui de la **remise**, pas celui de la date limite.

### Préparation des VM (v0.8.0)

Avant un TP, l'enseignant prépare d'un coup **toutes les VM de cours** avec un script à lui
(paquets, comptes, fichiers et services de départ du TP). Page **VM du cours → Préparation
des VM** (`prepare.php`), droit `local/proxmoxvm:preparevms` (enseignant éditeur et
gestionnaire par défaut).

**Scripts du cours.** Chaque script a un **nom** (par exemple `TPE-M2`), un **contenu** collé
ou téléversé (fichier `.sh`, 40 000 octets au plus ; fins de ligne Windows et anciens encodages
convertis), des **arguments** facultatifs, une **durée maximale** (15 min par défaut, plafond
fixé par l'administrateur : *Durée maximale d'un script de préparation*, 60 min par défaut)
et une case **Instantané**. Un script n'agit que sur les VM de son cours.

**Exécution.** *Lancer sur toutes les VM* (ou *Lancer sur cette VM*) crée une exécution par
VM, chacune en tâche adhoc :

- le script est envoyé par l'**agent invité QEMU** (encodé en base64, déposé dans un
  répertoire temporaire réservé à root), puis exécuté **en root** depuis `/root` : par bash, ou
  par l'interpréteur de sa ligne `#!`. L'environnement contient `DEBIAN_FRONTEND=noninteractive`,
  `NEEDRESTART_MODE=a` et `MOODLE_PREP=1` ;
- les **arguments** arrivent en `$1`, `$2`… Ils sont découpés comme dans un shell, guillemets
  compris, sans expansion : `$` et `!` restent tels quels. L'entrée standard est `/dev/null`,
  donc un `read` ne reçoit rien : passez en argument le mot de passe ou les réponses que le
  script demande ;
- une **VM allumée** est préparée tout de suite. Une **VM éteinte** est démarrée et maintenue
  (`holduntil`) sans être ouverte à l'élève, puis rééteinte. Les démarrages se font
  `maxwake` à la fois et partagent ce plafond avec les inspections. Une préparation et une
  inspection ne touchent jamais la même VM en même temps ;
- plusieurs VM sont préparées en parallèle, autant que de processus de tâches adhoc
  (`task_adhoc_concurrency_limit`, 3 par défaut, à relever pour une grande classe) ;
- le **tableau d'avancement** donne, par VM : en attente, en cours, réussie, échec, délai
  dépassé ou erreur, avec le code de sortie, la durée et la fin de la sortie (32 Ko). Un
  script modifié après son lancement n'est pas exécuté : il faut le relancer.

**Instantané après préparation.** Si la case est cochée, un instantané au nom du script
(`TPE-M2`) est pris dans chaque VM où le script a réussi. Un ancien instantané du même nom
est remplacé, et le kit de traçabilité est mis à jour avant, pour qu'il fasse partie de
l'instantané. La page propose ensuite **Remettre dans cet état** pour une VM, ou pour toutes
celles qui ont l'instantané. La remise en état passe par la même tâche que la
réinitialisation : arrêt, restauration, et redémarrage si l'accès est ouvert. Si la
vérification des TP est active, la trace d'une VM allumée est capturée juste avant. Les élèves
ne peuvent toujours pas restaurer d'instantané sur leur VM de cours. Sur un stockage **ZFS**,
Proxmox ne revient qu'au **dernier** instantané d'une VM.

**Trace des corrections.** Une inspection pour la correction commence **après la dernière
préparation** de la VM si elle a eu lieu pendant la période inspectée. Ainsi, ce qu'a fait le
script (installation de paquets, fichiers modifiés, comptes créés) n'est pas pris pour le
travail de l'élève. La page `trace.php` indique quand la période a été raccourcie ainsi.

**Journal et données personnelles.** Chaque exécution est enregistrée dans
`local_proxmoxvm_preprun` :

- qui l'a lancée, et quand ;
- le nom et l'empreinte SHA-256 du script ;
- la VM, le statut et le code de sortie ;
- la fin de la sortie ;
- l'instantané pris.

Les scripts sont dans `local_proxmoxvm_prepscript`. Les arguments y sont stockés en clair et
visibles des enseignants qui peuvent modifier le script : n'y mettez pas de secret qui
dépasse le TP. Les exécutions sont conservées `traceretentiondays` jours, comme les
inspections. Elles sont exportées et supprimées par l'API vie privée de Moodle, et supprimées
avec le cours.

**Écrire un script.**
- Rendez-le **rejouable** : une seconde exécution ne doit rien casser
  (`id -u eleve >/dev/null 2>&1 || useradd …`, `install -d`, `apt-get install -y`).
- Ne comptez pas sur un terminal : pas de `read` interactif, pas de `passwd` sans `chpasswd`.
- Terminez par `exit 0` si tout va bien ; un code non nul marque la VM en échec.
- Pas de `reboot` dans le script : l'agent perd la commande et l'exécution finit en erreur.
  S'il faut redémarrer, faites-le à part, ou laissez l'arrêt qui suit la préparation s'en
  charger.

**Prérequis.** Les mêmes que la vérification des TP : privilèges de l'agent invité sur le
rôle du jeton, `qemu-guest-agent` dans le gabarit, et cron chaque minute. La préparation ne
demande pas que la vérification des TP soit activée dans le cours.

## Console intégrée (M3)

**Architecture** — le navigateur ne parle **qu'à Moodle** ; Proxmox n'est jamais exposé.
Le navigateur ouvre un websocket vers un chemin **même origine** de Moodle (par défaut
`/pvews`), que ton serveur web **relaie vers le `vncwebsocket` de Proxmox en injectant le
token API**. Le ticket VNC est généré par Moodle **uniquement pour la VM de l'étudiant**
(vérification d'appartenance), et le proxy est **restreint au seul chemin `vncwebsocket`**.

### 1. Déposer noVNC dans le plugin

```bash
cd .../public/local/proxmoxvm/thirdparty
git clone --depth 1 --branch v1.5.0 https://github.com/novnc/noVNC.git novnc
# => .../thirdparty/novnc/core/rfb.js doit exister (conserver core/ ET vendor/)
```

### 2. Reverse proxy sur le serveur web de Moodle

Remplace `TON_SECRET` (secret du token) et `172.29.255.1` (ton nœud principal).
⚠️ **Garde la regex restreinte** au chemin `vncwebsocket` — sinon le token injecté
deviendrait exploitable pour toute l'API. Protège la conf (lisible par root uniquement).

**nginx** — dans le bloc `server { }` HTTPS de Moodle :

```nginx
location ~ ^/pvews/(nodes/[^/]+/qemu/[0-9]+/vncwebsocket)$ {
    proxy_pass https://172.29.255.1:8006/api2/json/$1$is_args$args;
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "upgrade";
    proxy_set_header Host 172.29.255.1:8006;
    proxy_set_header Authorization "PVEAPIToken=moodle@pve!moodleAPI=TON_SECRET";
    proxy_ssl_verify off;
    proxy_read_timeout 3600s;
    proxy_send_timeout 3600s;
}
```

**Apache** — `a2enmod proxy proxy_http proxy_wstunnel headers ssl` :

```apache
SSLProxyEngine on
SSLProxyVerify none
SSLProxyCheckPeerName off
<LocationMatch "^/pvews/nodes/[^/]+/qemu/[0-9]+/vncwebsocket$">
    RequestHeader set Authorization "PVEAPIToken=moodle@pve!moodleAPI=TON_SECRET"
</LocationMatch>
ProxyPassMatch "^/pvews/(nodes/[^/]+/qemu/[0-9]+/vncwebsocket)$" "wss://172.29.255.1:8006/api2/json/$1"
```

### 3. Côté plugin

- Le token doit avoir le privilège **VM.Console** (déjà dans le rôle plus haut).
- Réglages : **Activer la console intégrée** coché, **Chemin websocket** = `/pvews`
  (doit correspondre au proxy).
- Un bouton **Ouvrir la console** apparaît sur la VM (quand elle est allumée).

> Pas de mot de passe PVE ni d'exposition de Proxmox : l'auth se fait via le token injecté
> par le proxy, et le ticket VNC est limité à la VM de l'étudiant. La console fonctionne
> partout où l'étudiant joint Moodle (Moodle relaie en interne vers Proxmox).

## Mot de passe unique par VM (cloud-init)

Réglage **Définir un mot de passe unique par VM** (désactivé par défaut). Activé, chaque VM
reçoit à sa création un mot de passe aléatoire (14 caractères, sans caractères ambigus),
appliqué via **cloud-init `cipassword` avant le premier démarrage** — il est donc capturé
dans le snapshot `initial`, et une **réinitialisation conserve le même mot de passe**. Il est
stocké **chiffré** (API `\core\encryption` de Moodle, clé dans `moodledata/secret/`) et
affiché à l'étudiant sur sa page (sous « Afficher le mot de passe »).

Prérequis côté template :
- template **cloud-init** avec un utilisateur par défaut (`ciuser`) — fais-le correspondre au
  réglage *Nom d'utilisateur SSH* pour que l'indication `ssh user@ip` soit cohérente ;
- pour un login SSH par mot de passe : **`PasswordAuthentication yes`** dans le sshd de la VM.

> Les VM créées avant l'activation de l'option n'ont pas de mot de passe (rien n'est affiché) ;
> seules les nouvelles VM en reçoivent un.
