<?php
// This file is part of the local_proxmoxvm plugin for Moodle.
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * French strings for local_proxmoxvm.
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['apihost'] = 'Hôte Proxmox';
$string['apihost_desc'] = 'Nom d\'hôte ou IP du nœud Proxmox qui répond à l\'API (ex. le nœud principal 172.29.255.1).';
$string['apiport'] = 'Port de l\'API';
$string['autostart'] = 'Démarrer la VM après création';
$string['autostart_desc'] = 'Allumer automatiquement la VM une fois clonée et configurée.';
$string['clusterfull_body'] = 'Une machine virtuelle n\'a pas pu être créée car aucun nœud Proxmox ne dispose actuellement d\'assez de mémoire libre. La demande a été mise en file d\'attente et sera réessayée automatiquement. Libérez des ressources ou ajoutez de la capacité.';
$string['clusterfull_subject'] = 'Cluster Proxmox plein : création de VM en attente';
$string['cohorts'] = 'Cohortes de provisionnement';
$string['cohorts_desc'] = 'Les utilisateurs ajoutés à l\'une de ces cohortes reçoivent automatiquement une VM ; les retirer de toutes ces cohortes supprime leur VM automatique.';
$string['cores'] = 'Cœurs vCPU';
$string['cores_desc'] = 'Nombre de cœurs CPU virtuels attribués à chaque VM.';
$string['enableconsole'] = 'Activer la console intégrée';
$string['enableconsole_desc'] = 'Permettre aux utilisateurs d\'ouvrir la console noVNC de leur VM depuis Moodle (nécessite que le navigateur puisse joindre l\'hôte Proxmox).';
$string['errorapi'] = 'Erreur de l\'API Proxmox : {$a}';
$string['errorconnection'] = 'Impossible de se connecter à l\'API Proxmox : {$a}';
$string['errorlock'] = 'Impossible d\'obtenir le verrou de provisionnement ; la tâche sera réessayée.';
$string['errornocapacity'] = 'Aucun nœud Proxmox ne dispose actuellement d\'assez de mémoire libre pour héberger une nouvelle VM.';
$string['errornotconfigured'] = 'Le plugin Proxmox VM n\'est pas configuré (hôte, identifiant de jeton et secret sont requis).';
$string['errorsnapquota'] = 'Limite de snapshots atteinte ({$a} maximum). Supprimez d\'abord un snapshot existant.';
$string['errortask'] = 'La tâche Proxmox a échoué : {$a}';
$string['errortasktimeout'] = 'Délai dépassé en attendant la fin d\'une tâche Proxmox.';
$string['memory'] = 'RAM (Mo)';
$string['memory_desc'] = 'Quantité de RAM en mégaoctets attribuée à chaque VM.';
$string['messageprovider:clusterfull'] = 'Notifications de cluster Proxmox plein';
$string['nodemap'] = 'Nœuds et templates';
$string['nodemap_desc'] = 'Une ligne par nœud disponible pour le provisionnement, au format <code>nœud|vmidtemplate|stockage</code> (un quatrième champ optionnel <code>|maxvms</code> est réservé). Les lignes commençant par # sont ignorées. Exemple :<br><code>pve-node1|9000|local-lvm</code><br><code>pve-node2|9001|local-lvm</code>';
$string['pluginname'] = 'Proxmox VM';
$string['privacy:metadata:local_proxmoxvm'] = 'Informations sur la VM Proxmox provisionnée pour chaque utilisateur.';
$string['privacy:metadata:local_proxmoxvm:ipaddress'] = 'La dernière adresse IP connue de la VM de l\'utilisateur.';
$string['privacy:metadata:local_proxmoxvm:node'] = 'Le nœud Proxmox hébergeant la VM de l\'utilisateur.';
$string['privacy:metadata:local_proxmoxvm:timecreated'] = 'La date de création de l\'enregistrement de la VM.';
$string['privacy:metadata:local_proxmoxvm:userid'] = 'L\'identifiant de l\'utilisateur propriétaire de la VM.';
$string['privacy:metadata:local_proxmoxvm:vmid'] = 'Le VMID Proxmox de la VM de l\'utilisateur.';
$string['privacy:metadata:proxmox'] = 'Pour créer et gérer la VM, le nom d\'utilisateur sert à nommer la VM sur le cluster Proxmox.';
$string['privacy:metadata:proxmox:username'] = 'Le nom d\'utilisateur Moodle, utilisé pour construire un nom de VM traçable.';
$string['proxmoxvm:console'] = 'Accéder à la console intégrée de sa propre VM';
$string['proxmoxvm:control'] = 'Allumer/éteindre et gérer les snapshots de sa propre VM';
$string['proxmoxvm:manage'] = 'Gérer les VM des autres utilisateurs et créer des VM supplémentaires';
$string['proxmoxvm:view'] = 'Voir les informations de sa propre VM';
$string['settings_connection'] = 'Connexion Proxmox';
$string['settings_connection_desc'] = 'Identifiants utilisés par Moodle pour dialoguer avec l\'API Proxmox. Utilisez un jeton d\'API dédié avec un rôle au moindre privilège.';
$string['settings_console'] = 'Console';
$string['settings_provisioning'] = 'Provisionnement';
$string['snapshotquota'] = 'Quota de snapshots';
$string['snapshotquota_desc'] = 'Nombre maximum de snapshots qu\'un utilisateur peut conserver par VM (0 = illimité).';
$string['task_deprovision'] = 'Supprimer une VM Proxmox';
$string['task_provision'] = 'Créer une VM Proxmox';
$string['task_reconcile'] = 'Rafraîchir l\'état des VM Proxmox';
$string['tokenid'] = 'Identifiant du jeton d\'API';
$string['tokenid_desc'] = 'Identifiant complet du jeton au format <code>utilisateur@realm!nomjeton</code> (ex. <code>moodle@pve!moodle</code>).';
$string['tokensecret'] = 'Secret du jeton d\'API';
$string['tokensecret_desc'] = 'Le secret (UUID) affiché une seule fois lors de la création du jeton d\'API.';
$string['verifytls'] = 'Vérifier le certificat TLS';
$string['verifytls_desc'] = 'Vérifier le certificat TLS de Proxmox. À désactiver uniquement si le cluster utilise un certificat auto-signé que Moodle ne peut pas valider.';

// M2 - tableau de bord & contrôles utilisateur.
$string['action_reboot'] = 'Redémarrer';
$string['action_start'] = 'Allumer';
$string['action_stop'] = 'Éteindre';
$string['actionqueued'] = 'Commande envoyée à la VM.';
$string['allvms'] = 'Toutes les machines virtuelles';
$string['col_actions'] = 'Actions';
$string['col_node'] = 'Nœud';
$string['col_origin'] = 'Origine';
$string['col_state'] = 'État';
$string['col_user'] = 'Utilisateur';
$string['confirmdeletevm'] = 'Supprimer définitivement la VM de {$a} ? Cela détruit la machine virtuelle dans Proxmox.';
$string['confirmrollback'] = 'Restaurer la VM au snapshot « {$a} » ? La VM sera arrêtée puis redémarrée, et toute modification effectuée depuis ce snapshot sera perdue.';
$string['confirmsnapshotdelete'] = 'Supprimer le snapshot « {$a} » ?';
$string['createextravm'] = 'Créer une VM supplémentaire';
$string['createsnapshot'] = 'Créer un snapshot';
$string['deletesnapshot'] = 'Supprimer';
$string['deletevm'] = 'Supprimer la VM';
$string['field_description'] = 'Description';
$string['field_ip'] = 'Adresse IP';
$string['field_ssh'] = 'SSH';
$string['field_vmid'] = 'ID de la VM';
$string['ipunknown'] = 'Pas encore disponible';
$string['managevms'] = 'Gérer les VM';
$string['mymachine'] = 'Ma machine virtuelle';
$string['noeligibleusers'] = 'Aucun utilisateur trouvé dans les cohortes de provisionnement.';
$string['nosnapshots'] = 'Aucun snapshot.';
$string['novm'] = 'Vous n\'avez pas encore de machine virtuelle.';
$string['novmsyet'] = 'Aucune machine virtuelle n\'a encore été créée.';
$string['origin_auto'] = 'Automatique (cohorte)';
$string['origin_manual'] = 'Manuelle (enseignant)';
$string['quotareached'] = 'Quota de snapshots atteint. Supprimez-en un pour en créer un nouveau.';
$string['recordnotfound'] = 'Machine virtuelle introuvable, ou elle ne vous appartient pas.';
$string['rollback'] = 'Restaurer';
$string['rollbackqueued'] = 'Restauration lancée en arrière-plan. La VM va redémarrer.';
$string['snapshotcreated'] = 'Snapshot créé.';
$string['snapshotdeleted'] = 'Snapshot supprimé.';
$string['snapshotname'] = 'Nom du snapshot';
$string['snapshots'] = 'Snapshots';
$string['sshuser'] = 'Nom d\'utilisateur SSH';
$string['sshuser_desc'] = 'Nom d\'utilisateur affiché dans l\'indication « ssh user@ip » sur la page utilisateur (laisser vide pour masquer).';
$string['state_deprovisioning'] = 'Suppression';
$string['state_error'] = 'Erreur';
$string['state_pending'] = 'En attente';
$string['state_provisioning'] = 'Création';
$string['state_ready'] = 'Prête';
$string['status_running'] = 'Allumée';
$string['status_stopped'] = 'Éteinte';
$string['status_unknown'] = 'Inconnu';
$string['task_snapshotrollback'] = 'Restaurer un snapshot de VM';
$string['vmcreatequeued'] = 'Création de la VM demandée.';
$string['vmdeletequeued'] = 'Suppression de la VM demandée.';
$string['vmerror'] = 'Un problème est survenu lors de la création de votre machine virtuelle. Un administrateur a été notifié.';
$string['vmpending'] = 'Votre machine virtuelle est en cours de création. Revenez dans quelques minutes.';

// Snapshot initial / réinitialisation.
$string['confirmreset'] = 'Réinitialiser la VM à son état initial ? Tout votre travail sur cette VM sera définitivement perdu.';
$string['errorcannotdeleteinitial'] = 'Le snapshot initial est protégé et ne peut pas être supprimé.';
$string['errorreservedname'] = 'Ce nom de snapshot est réservé. Veuillez en choisir un autre.';
$string['resetqueued'] = 'Réinitialisation lancée en arrière-plan. La VM va être restaurée puis redémarrée.';
$string['resetvm'] = 'Réinitialiser la VM';
$string['resetvm_help'] = 'Restaure la VM à son état initial (utile si elle ne démarre plus). Vos modifications seront perdues.';

// M3 - console intégrée.
$string['console_authfailed'] = 'Échec d\'authentification de la console.';
$string['console_connected'] = 'Connecté';
$string['console_connecting'] = 'Connexion…';
$string['console_ctrlaltdel'] = 'Ctrl+Alt+Suppr';
$string['console_disconnected'] = 'Déconnecté';
$string['console_title'] = 'Console — {$a}';
$string['consolewspath'] = 'Chemin websocket de la console';
$string['consolewspath_desc'] = 'Chemin (même origine) que ton serveur web relaie vers le endpoint vncwebsocket de Proxmox (en injectant le token API). Doit correspondre à la configuration de ton serveur web. Par défaut : /pvews';
$string['errorconsoledisabled'] = 'La console intégrée est désactivée.';
$string['openconsole'] = 'Ouvrir la console';

// Mot de passe par VM.
$string['field_password'] = 'Mot de passe';
$string['privacy:metadata:local_proxmoxvm:cipassword'] = 'Le mot de passe de la VM (stocké chiffré).';
$string['setpassword'] = 'Définir un mot de passe unique par VM';
$string['setpassword_desc'] = 'À la création, définit un mot de passe aléatoire unique via cloud-init (remplace celui du template) et l\'affiche à l\'étudiant. Nécessite des templates cloud-init avec un utilisateur par défaut (ciuser) et l\'authentification SSH par mot de passe activée dans la VM.';
$string['showpassword'] = 'Afficher le mot de passe';

// Interrupteur d'accès par cohorte.
$string['accessblocked'] = 'Accès bloqué';
$string['accessblocked_student'] = 'L\'accès à votre machine virtuelle est fermé pour le moment par votre enseignant. Il sera rétabli lorsque votre enseignant le rouvrira.';
$string['accessblockedsince'] = 'depuis le {$a}';
$string['accessopen'] = 'Accès ouvert';
$string['blockaccess'] = 'Bloquer l\'accès';
$string['cohortaccess'] = 'Accès aux VM par cohorte';
$string['cohortaccess_desc'] = 'Bloquer une cohorte empêche ses membres de voir, piloter ou ouvrir la console de leurs VM depuis Moodle, et éteint leurs VM personnelles (elles sont maintenues éteintes tant que l\'accès est bloqué). Les VM de cours ne sont pas concernées : elles suivent l\'interrupteur de leur cours. Rétablir l\'accès laisse les VM éteintes : les étudiants les rallument depuis leur page.';
$string['cohortblocked'] = 'Accès bloqué pour {$a}. Ses VM sont en cours d\'extinction en arrière-plan.';
$string['cohortunblocked'] = 'Accès rétabli pour {$a}. Les étudiants peuvent rallumer leurs VM.';
$string['col_access'] = 'Accès';
$string['col_cohort'] = 'Cohorte';
$string['col_members'] = 'Membres';
$string['col_vms'] = 'VM';
$string['confirmblockcohort'] = 'Bloquer l\'accès aux VM pour la cohorte « {$a->name} » ? Ses membres ne pourront plus utiliser leurs VM depuis Moodle, et toutes leurs VM personnelles seront éteintes ({$a->running} actuellement allumée(s)). Leurs VM de cours ne sont pas concernées.';
$string['nocohortsenabled'] = 'Aucune cohorte de provisionnement n\'est cochée dans les réglages du plugin.';
$string['task_poweroff'] = 'Éteindre une VM Proxmox (accès fermé)';
$string['unblockaccess'] = 'Rétablir l\'accès';
$string['vmsrunning'] = '{$a->running} allumée(s) / {$a->total}';

// VM de cours.
$string['accessclosed'] = 'Accès fermé';
$string['accessclosed_disabled'] = 'Les VM de ce cours ont été désactivées par votre enseignant.';
$string['accessclosed_error'] = 'Cette VM n\'est pas accessible pour le moment. {$a}';
$string['accessclosed_exam'] = 'Cette VM est fermée pendant l\'évaluation en cours : seule la VM du cours évalué est accessible.';
$string['accessclosed_hours'] = 'Cette VM de cours n\'est accessible que pendant vos heures de cours.';
$string['accessclosed_hours_next'] = 'Cette VM de cours n\'est accessible que pendant vos heures de cours. Prochaine ouverture : {$a}.';
$string['accessclosed_switchoff'] = 'Cette VM de cours n\'est pas ouverte pour le moment : votre enseignant l\'ouvre pour les séances qui l\'utilisent.';
$string['accessopen_until'] = 'Accessible jusqu\'à {$a} : la VM sera alors éteinte automatiquement. Pensez à enregistrer votre travail avant.';
$string['accessreason_cohort'] = 'Cohorte bloquée';
$string['accessreason_disabled'] = 'VM de cours désactivées';
$string['accessreason_exam'] = 'Mode évaluation';
$string['accessreason_hours'] = 'Hors heures de cours';
$string['accessreason_switchoff'] = 'Accès fermé';
$string['accessuntil'] = 'jusqu\'à {$a}';
$string['confirmdisablecoursevms'] = 'Désactiver les VM de ce cours ? Les {$a} VM de cours des élèves seront définitivement supprimées dans Proxmox, avec tout leur contenu.';
$string['confirmresetallcoursevms'] = 'Réinitialiser toutes les VM de ce cours à leur état initial ? Tout le travail des élèves sur ces VM sera définitivement perdu.';
$string['confirmresetcoursevm'] = 'Réinitialiser la VM de cours de {$a} à son état initial ? Tout son travail sur cette VM sera définitivement perdu.';
$string['courseaccess'] = 'Accès aux VM du cours';
$string['courseaccess_closedmsg'] = 'Accès fermé. Les VM du cours sont éteintes en arrière-plan.';
$string['courseaccess_editslots'] = 'Gérer les heures de cours';
$string['courseaccess_hourserror'] = 'Impossible de lire les heures de cours ({$a}) : les VM restent fermées par sécurité.';
$string['courseaccess_noplugin'] = 'Le plugin Heures de cours (local_classhours) n\'est pas installé : l\'interrupteur seul décide de l\'accès.';
$string['courseaccess_noslots'] = 'Aucun créneau n\'est configuré pour ce cours : l\'interrupteur seul décide de l\'accès.';
$string['courseaccess_off'] = 'Fermé';
$string['courseaccess_on'] = 'Ouvert';
$string['courseaccess_opencount'] = 'VM accessibles en ce moment : {$a->open} / {$a->total}';
$string['courseaccess_openedmsg'] = 'Accès ouvert. Les VM s\'ouvrent et démarrent pendant les heures de cours des élèves.';
$string['courseaccess_slotnext'] = 'Prochain créneau : {$a}.';
$string['courseaccess_slotnone'] = 'Aucun créneau dans les 60 prochains jours.';
$string['courseaccess_slotnow'] = 'Créneau en cours (au moins un groupe) jusqu\'à {$a}, tolérance comprise.';
$string['courseaccess_switch'] = 'Interrupteur d\'accès';
$string['courseaccess_turnoff'] = 'Fermer l\'accès';
$string['courseaccess_turnon'] = 'Ouvrir l\'accès';
$string['courseaccess_withslots'] = 'Les heures de cours s\'appliquent : interrupteur ouvert, chaque élève n\'a accès à sa VM que pendant ses créneaux (groupes, vacances, ouvertures exceptionnelles et tolérance compris). Les VM démarrent au début du créneau et s\'éteignent à la fin.';
$string['coursetemplates'] = 'Gabarits des VM du cours';
$string['coursetemplates_custom'] = 'Les VM de ce cours sont des clones d\'un gabarit propre au cours (réglé par un administrateur).';
$string['coursetemplates_desc'] = 'Laissez vide pour cloner les gabarits globaux du plugin. Sinon, une ligne par nœud, au même format que le réglage global : <code>nœud|vmidgabarit|stockage</code> (le nœud le moins chargé est choisi). Ne s\'applique qu\'aux VM créées ensuite : une réinitialisation garde le gabarit d\'origine.';
$string['coursetemplates_global'] = 'Les VM de ce cours sont des clones des gabarits globaux.';
$string['coursevmof'] = 'VM du cours';
$string['coursevms'] = 'VM du cours';
$string['coursevms_createmissing'] = 'Créer les VM manquantes';
$string['coursevms_disable'] = 'Désactiver et supprimer les VM du cours';
$string['coursevms_disable_desc'] = 'Supprime définitivement toutes les VM de ce cours (en fin d\'année par exemple).';
$string['coursevms_disabledmsg'] = 'VM du cours désactivées : {$a} suppression(s) de VM en file d\'attente.';
$string['coursevms_enable'] = 'Activer les VM du cours';
$string['coursevms_enabledmsg'] = 'VM du cours activées : {$a} création(s) de VM en file d\'attente.';
$string['coursevms_intro'] = 'Chaque élève du cours reçoit une VM propre au cours, distincte de sa VM personnelle (pour les TP évalués par exemple). Elle n\'est accessible que lorsque l\'accès est ouvert, et seulement pendant les heures de cours si le cours en a. Le blocage par cohorte ne la concerne pas.';
$string['coursevms_list'] = 'VM des élèves';
$string['coursevms_maintenance'] = 'Réinitialisation et suppression';
$string['coursevms_missing'] = '{$a} élève(s) n\'ont pas encore de VM de cours.';
$string['coursevms_resetall'] = 'Réinitialiser toutes les VM';
$string['coursevms_resetall_desc'] = 'Remet toutes les VM du cours dans leur état initial, avant un nouveau TP évalué par exemple. Le travail des élèves sur ces VM est perdu.';
$string['coursevms_resetmsg'] = '{$a} réinitialisation(s) lancée(s) en arrière-plan.';
$string['coursevms_statusnote'] = 'Alimentation et IP : dernières valeurs connues, rafraîchies toutes les 5 minutes.';
$string['coursevms_syncedmsg'] = '{$a->created} création(s) et {$a->removed} suppression(s) de VM en file d\'attente.';
$string['coursevms_willcreate'] = '{$a} élève(s) recevront une VM de cours, créée en arrière-plan par le cron. Les élèves inscrits plus tard en recevront une automatiquement.';
$string['errornodemap'] = 'Gabarits invalides : chaque ligne doit être au format nœud|vmidgabarit|stockage.';
$string['exammode'] = 'Mode évaluation';
$string['exammode_desc'] = 'Tant que la VM de cours d\'un élève est ouverte, toutes ses autres VM (personnelle, supplémentaires, VM d\'autres cours) sont fermées et éteintes. Elles sont rouvertes quand la VM de cours se ferme : les VM personnelles restent éteintes (l\'élève les rallume depuis sa page), une VM d\'un autre cours redémarre si son propre accès est ouvert.';
$string['exammode_label'] = 'Fermer les autres VM des élèves pendant que leur VM de cours est ouverte';
$string['origin_course'] = 'VM de cours';
$string['privacy:metadata:local_proxmoxvm:courseid'] = 'Le cours auquel appartient une VM de cours.';
$string['proxmoxvm:coursevm'] = 'Recevoir une VM de cours dans les cours qui les activent';
$string['proxmoxvm:managecourse'] = 'Gérer les VM de cours d\'un cours (accès, mode évaluation, réinitialisation)';
$string['task_accesssync'] = 'Appliquer les règles d\'accès aux VM (heures de cours, interrupteurs)';
$string['task_poweron'] = 'Démarrer une VM de cours à l\'ouverture de l\'accès';

// Lab verification.
$string['col_traces'] = 'Inspections';
$string['coursevm_nosnapshots'] = 'Les snapshots, la restauration et la réinitialisation ne sont pas disponibles sur une VM de cours : votre enseignant la réinitialise si besoin.';
$string['coursevm_nosnapshots_note'] = 'VM de cours : ni snapshot, ni restauration, ni réinitialisation. Prévenez votre enseignant si la VM ne fonctionne plus.';
$string['coursevm_traced_note'] = 'Les commandes exécutées sur cette VM sont enregistrées, et son état est vérifié lors de la correction de vos TP (elle peut être démarrée automatiquement pour cela, sans vous être ouverte).';
$string['erroragent'] = 'Agent invité QEMU : {$a}';
$string['erroragenttimeout'] = 'La commande lancée par l\'agent invité QEMU ne s\'est pas terminée à temps.';
$string['errorinspect'] = 'L\'inspection de la VM a échoué : {$a}';
$string['labverify'] = 'Vérification des TP';
$string['labverify_desc'] = 'Activée, elle permet à la Correction IA des devoirs (et aux enseignants, depuis la colonne Inspections) d\'inspecter les VM de cours des élèves par l\'agent invité QEMU : commandes tapées avec leur heure, sudo, paquets installés, connexions, services, fichiers modifiés, ainsi que les vérifications écrites dans chaque devoir, exécutées en root dans la VM. Une VM éteinte est démarrée pour l\'inspection sans être ouverte à l\'élève, puis rééteinte. Les élèves en sont informés sur la page de leur VM, et chaque inspection est journalisée.';
$string['labverify_installkit'] = 'Installer ou mettre à jour le kit de traçabilité';
$string['labverify_installkit_desc'] = 'Le kit horodate et journalise chaque commande tapée dans un shell de la VM (root compris). Installé tout de suite dans les VM allumées, à leur prochain démarrage dans les autres.';
$string['labverify_kitcount'] = 'Kit de traçabilité à jour dans {$a->ok} VM sur {$a->total}.';
$string['labverify_kitmissing'] = 'Kit absent ou ancien';
$string['labverify_kitok'] = 'Kit à jour';
$string['labverify_kitqueued'] = 'Installation du kit en file d\'attente pour {$a} VM.';
$string['labverify_label'] = 'Autoriser l\'inspection des VM de cours pour la correction';
$string['labverify_off'] = 'La vérification des TP n\'est pas activée dans ce cours (voir la page des VM de cours).';
$string['labverify_savedmsg'] = 'Modifications enregistrées. Installation du kit en file d\'attente pour {$a} VM.';
$string['maxwake'] = 'VM démarrées en même temps pour les inspections';
$string['maxwake_desc'] = 'Une VM de cours éteinte est démarrée pour son inspection, puis rééteinte. Ce réglage limite le nombre de VM démarrées en même temps ; les autres inspections attendent.';
$string['privacy:metadata:local_proxmoxvm_trace'] = 'Inspections des VM de cours (vérification des TP) : ce qui a été lu dans la VM de l\'élève.';
$string['privacy:metadata:local_proxmoxvm_trace:courseid'] = 'Le cours de la VM inspectée.';
$string['privacy:metadata:local_proxmoxvm_trace:payload'] = 'Le résultat de l\'inspection : commandes tapées, connexions, services, fichiers modifiés et sortie des vérifications de l\'enseignant.';
$string['privacy:metadata:local_proxmoxvm_trace:timecollected'] = 'La date de l\'inspection.';
$string['privacy:metadata:local_proxmoxvm_trace:userid'] = 'L\'élève dont la VM a été inspectée.';
$string['settings_verify'] = 'Vérification des TP';
$string['settings_verify_desc'] = 'Inspection des VM de cours par l\'agent invité QEMU, activée cours par cours sur la page des VM de cours. Le jeton API doit avoir VM.Monitor (Proxmox VE 8 et avant) ou VM.GuestAgent.Audit et VM.GuestAgent.Unrestricted (Proxmox VE 9).';
$string['task_inspectvm'] = 'Inspecter une VM de cours';
$string['task_installtrace'] = 'Installer le kit de traçabilité dans une VM de cours';
$string['trace_check'] = 'Vérification';
$string['trace_check_skipped'] = 'Non exécutée';
$string['trace_check_timeout'] = 'Délai dépassé';
$string['trace_checks'] = 'Vérifications';
$string['trace_collected'] = 'Date';
$string['trace_detail'] = 'Inspection du {$a}';
$string['trace_errors'] = 'Erreurs du collecteur ({$a})';
$string['trace_event'] = 'Événement';
$string['trace_exitcode'] = 'Code de sortie';
$string['trace_files'] = 'Fichiers modifiés dans la période ({$a})';
$string['trace_flag_files_truncated'] = 'Trop de fichiers modifiés : liste tronquée';
$string['trace_flag_history_devnull'] = 'Historique du shell envoyé vers /dev/null pour';
$string['trace_flag_history_disabled'] = 'Historique du shell désactivé dans';
$string['trace_flag_journal_volatile'] = 'Journal non persistant : les traces d\'avant le dernier démarrage sont perdues';
$string['trace_flag_no_journalctl'] = 'Pas de journal systemd';
$string['trace_flag_output_truncated'] = 'Sortie de l\'inspection tronquée';
$string['trace_flag_tptrace_missing'] = 'Kit de traçabilité absent';
$string['trace_flags'] = 'Points d\'attention';
$string['trace_hist_inwindow'] = 'Dans la période';
$string['trace_hist_lines'] = 'Commandes';
$string['trace_hist_missing'] = 'absent';
$string['trace_hist_timed'] = 'Horodatées';
$string['trace_hist_untimed'] = 'Non horodatées';
$string['trace_histories'] = 'Historiques du shell';
$string['trace_hostname'] = 'Nom d\'hôte';
$string['trace_initiator'] = 'Demandée par';
$string['trace_inspectnow'] = 'Inspecter maintenant';
$string['trace_inspectnow_desc'] = 'L\'inspection s\'exécute en arrière-plan dans les minutes qui suivent (la VM est démarrée si elle est éteinte, puis rééteinte). Rechargez cette page pour la voir.';
$string['trace_inspectqueued'] = 'Inspection mise en file d\'attente.';
$string['trace_kind'] = 'Type';
$string['trace_kind_apt'] = 'Paquet';
$string['trace_kind_cmd'] = 'Commande';
$string['trace_kind_f2b'] = 'fail2ban';
$string['trace_kind_login'] = 'Connexion';
$string['trace_kind_service'] = 'Service';
$string['trace_kind_sudo'] = 'sudo';
$string['trace_kit'] = 'Kit de traçabilité';
$string['trace_kit_none'] = 'Non installé';
$string['trace_kit_version'] = 'Version {$a}';
$string['trace_noagent'] = 'L\'agent invité QEMU de la VM ne répond pas.';
$string['trace_noevents'] = 'Rien d\'enregistré dans la période.';
$string['trace_os'] = 'Système';
$string['trace_output'] = 'Sortie';
$string['trace_owner'] = 'Propriétaire';
$string['trace_path'] = 'Chemin';
$string['trace_pending'] = 'Une inspection de cet élève attend son exécution.';
$string['trace_purpose'] = 'Motif';
$string['trace_purpose_correction'] = 'Correction';
$string['trace_purpose_manual'] = 'Manuelle';
$string['trace_purpose_reset'] = 'Avant réinitialisation';
$string['trace_sha256'] = 'Empreinte SHA-256';
$string['trace_script'] = 'Script d\'analyse';
$string['trace_shown'] = 'Affichée ci-dessous';
$string['trace_since_creation'] = 'Depuis la création de la VM';
$string['trace_since_days'] = '{$a} dernier(s) jour(s)';
$string['trace_size'] = 'Taille';
$string['trace_stat_dropped_apt'] = 'Événements de paquets écartés (plafond)';
$string['trace_stat_dropped_cmd'] = 'Commandes écartées (plafond)';
$string['trace_stat_dropped_f2b'] = 'Événements fail2ban écartés (plafond)';
$string['trace_stat_dropped_login'] = 'Connexions écartées (plafond)';
$string['trace_stat_dropped_service'] = 'Événements de services écartés (plafond)';
$string['trace_stat_dropped_sudo'] = 'Événements sudo écartés (plafond)';
$string['trace_stat_ssh_failed'] = 'Connexions SSH échouées';
$string['trace_status'] = 'Statut';
$string['trace_status_busy'] = 'Occupé, réessayé plus tard';
$string['trace_status_disabled'] = 'Vérification désactivée';
$string['trace_status_error'] = 'Erreur';
$string['trace_status_noagent'] = 'Agent muet';
$string['trace_status_novm'] = 'Pas de VM de cours prête';
$string['trace_status_ok'] = 'OK';
$string['trace_status_stopped'] = 'VM éteinte';
$string['trace_time'] = 'Heure';
$string['trace_timeline'] = 'Chronologie ({$a} événements)';
$string['trace_untimed'] = 'Lignes d\'historique non horodatées ({$a})';
$string['trace_users'] = 'Comptes';
$string['trace_view'] = 'Voir';
$string['trace_vm'] = 'VM';
$string['trace_window'] = 'Période';
$string['trace_woke'] = 'VM démarrée pour l\'inspection';
$string['traceretentiondays'] = 'Conservation du journal des inspections (jours)';
$string['traceretentiondays_desc'] = 'Les inspections plus anciennes sont supprimées (0 = les garder). La Correction IA conserve sa propre copie de ce qu\'elle a utilisé avec la note.';
$string['traces'] = 'Inspections';
$string['traces_back'] = '← Retour aux VM de cours';
$string['traces_count'] = '{$a} inspection(s)';
$string['traces_intro'] = 'Ce qui a été lu dans la VM de cours de l\'élève à chaque inspection : commandes tapées avec leur heure, sudo, paquets, connexions, services, fichiers modifiés, et sortie des vérifications. L\'élève, root dans sa VM, pourrait en modifier le contenu : à lire comme un indice, pas comme une preuve.';
$string['traces_list'] = 'Inspections';
$string['traces_none'] = 'Aucune inspection pour l\'instant.';
$string['traces_of'] = 'Inspections de la VM de cours de {$a}';
