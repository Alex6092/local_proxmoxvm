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
 * English strings for local_proxmoxvm.
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['apihost'] = 'Proxmox host';
$string['apihost_desc'] = 'Hostname or IP of the Proxmox node that answers the API (e.g. the main node 172.29.255.1).';
$string['apiport'] = 'API port';
$string['autostart'] = 'Start VM after creation';
$string['autostart_desc'] = 'Power the VM on automatically once it has been cloned and configured.';
$string['clusterfull_body'] = 'A virtual machine could not be created because no Proxmox node currently has enough free memory. The request has been queued and will be retried automatically. Free up resources or add capacity.';
$string['clusterfull_subject'] = 'Proxmox cluster full: VM creation queued';
$string['cohorts'] = 'Provisioning cohorts';
$string['cohorts_desc'] = 'Users added to any of these cohorts get a VM automatically; removing them from all of these cohorts deletes their automatic VM.';
$string['cores'] = 'vCPU cores';
$string['cores_desc'] = 'Number of virtual CPU cores assigned to each VM.';
$string['enableconsole'] = 'Enable integrated console';
$string['enableconsole_desc'] = 'Allow users to open the noVNC console of their VM from within Moodle (requires the browser to reach the Proxmox host).';
$string['errorapi'] = 'Proxmox API error: {$a}';
$string['errorconnection'] = 'Could not connect to the Proxmox API: {$a}';
$string['errorlock'] = 'Could not acquire the provisioning lock; the task will be retried.';
$string['errornocapacity'] = 'No Proxmox node currently has enough free memory to host a new VM.';
$string['errornotconfigured'] = 'The Proxmox VM plugin is not configured (host, token ID and secret are required).';
$string['errorsnapquota'] = 'Snapshot limit reached ({$a} maximum). Delete an existing snapshot first.';
$string['errortask'] = 'Proxmox task failed: {$a}';
$string['errortasktimeout'] = 'Timed out waiting for a Proxmox task to finish.';
$string['memory'] = 'RAM (MB)';
$string['memory_desc'] = 'Amount of RAM in megabytes assigned to each VM.';
$string['messageprovider:clusterfull'] = 'Proxmox cluster full notifications';
$string['nodemap'] = 'Nodes and templates';
$string['nodemap_desc'] = 'One line per node available for provisioning, in the form <code>node|templatevmid|storage</code> (an optional fourth field <code>|maxvms</code> is reserved). Lines starting with # are ignored. Example:<br><code>pve-node1|9000|local-lvm</code><br><code>pve-node2|9001|local-lvm</code>';
$string['pluginname'] = 'Proxmox VM';
$string['privacy:metadata:local_proxmoxvm'] = 'Information about the Proxmox VM provisioned for each user.';
$string['privacy:metadata:local_proxmoxvm:ipaddress'] = 'The last known IP address of the user\'s VM.';
$string['privacy:metadata:local_proxmoxvm:node'] = 'The Proxmox node hosting the user\'s VM.';
$string['privacy:metadata:local_proxmoxvm:timecreated'] = 'The time the VM record was created.';
$string['privacy:metadata:local_proxmoxvm:userid'] = 'The ID of the user who owns the VM.';
$string['privacy:metadata:local_proxmoxvm:vmid'] = 'The Proxmox VMID of the user\'s VM.';
$string['privacy:metadata:proxmox'] = 'To create and manage the VM, the username is used to name the VM on the Proxmox cluster.';
$string['privacy:metadata:proxmox:username'] = 'The Moodle username, used to build a traceable VM name.';
$string['proxmoxvm:console'] = 'Access the integrated console of your own VM';
$string['proxmoxvm:control'] = 'Power and snapshot your own VM';
$string['proxmoxvm:manage'] = 'Manage other users\' VMs and create extra VMs';
$string['proxmoxvm:view'] = 'View your own VM information';
$string['settings_connection'] = 'Proxmox connection';
$string['settings_connection_desc'] = 'Credentials used by Moodle to talk to the Proxmox API. Use a dedicated API token with a least-privilege role.';
$string['settings_console'] = 'Console';
$string['settings_provisioning'] = 'Provisioning';
$string['snapshotquota'] = 'Snapshot quota';
$string['snapshotquota_desc'] = 'Maximum number of snapshots a user may keep per VM (0 = unlimited).';
$string['task_deprovision'] = 'Delete a Proxmox VM';
$string['task_provision'] = 'Create a Proxmox VM';
$string['task_reconcile'] = 'Refresh Proxmox VM status';
$string['tokenid'] = 'API token ID';
$string['tokenid_desc'] = 'Full token identifier in the form <code>user@realm!tokenname</code> (e.g. <code>moodle@pve!moodle</code>).';
$string['tokensecret'] = 'API token secret';
$string['tokensecret_desc'] = 'The secret UUID shown once when the API token was created.';
$string['verifytls'] = 'Verify TLS certificate';
$string['verifytls_desc'] = 'Verify the Proxmox TLS certificate. Disable only if the cluster uses a self-signed certificate that Moodle cannot validate.';

// M2 - user dashboard & controls.
$string['action_reboot'] = 'Restart';
$string['action_start'] = 'Start';
$string['action_stop'] = 'Shut down';
$string['actionqueued'] = 'Command sent to the VM.';
$string['allvms'] = 'All virtual machines';
$string['col_actions'] = 'Actions';
$string['col_node'] = 'Node';
$string['col_origin'] = 'Origin';
$string['col_state'] = 'State';
$string['col_user'] = 'User';
$string['confirmdeletevm'] = 'Permanently delete the VM of {$a}? This destroys the virtual machine in Proxmox.';
$string['confirmrollback'] = 'Roll the VM back to snapshot "{$a}"? The VM will be stopped and restarted, and any change made since that snapshot will be lost.';
$string['confirmsnapshotdelete'] = 'Delete snapshot "{$a}"?';
$string['createextravm'] = 'Create an extra VM';
$string['createsnapshot'] = 'Create snapshot';
$string['deletesnapshot'] = 'Delete';
$string['deletevm'] = 'Delete VM';
$string['field_description'] = 'Description';
$string['field_ip'] = 'IP address';
$string['field_ssh'] = 'SSH';
$string['field_vmid'] = 'VM ID';
$string['ipunknown'] = 'Not available yet';
$string['managevms'] = 'Manage VMs';
$string['mymachine'] = 'My virtual machine';
$string['noeligibleusers'] = 'No users found in the provisioning cohorts.';
$string['nosnapshots'] = 'No snapshots.';
$string['novm'] = 'You do not have a virtual machine yet.';
$string['novmsyet'] = 'No virtual machine has been created yet.';
$string['origin_auto'] = 'Automatic (cohort)';
$string['origin_manual'] = 'Manual (teacher)';
$string['quotareached'] = 'Snapshot quota reached. Delete a snapshot to create a new one.';
$string['recordnotfound'] = 'Virtual machine not found, or it does not belong to you.';
$string['rollback'] = 'Restore';
$string['rollbackqueued'] = 'Restore started in the background. The VM will restart.';
$string['snapshotcreated'] = 'Snapshot created.';
$string['snapshotdeleted'] = 'Snapshot deleted.';
$string['snapshotname'] = 'Snapshot name';
$string['snapshots'] = 'Snapshots';
$string['sshuser'] = 'SSH username';
$string['sshuser_desc'] = 'Username shown in the "ssh user@ip" hint on the user page (leave empty to hide the hint).';
$string['state_deprovisioning'] = 'Deleting';
$string['state_error'] = 'Error';
$string['state_pending'] = 'Pending';
$string['state_provisioning'] = 'Creating';
$string['state_ready'] = 'Ready';
$string['status_running'] = 'Running';
$string['status_stopped'] = 'Stopped';
$string['status_unknown'] = 'Unknown';
$string['task_snapshotrollback'] = 'Roll back a VM snapshot';
$string['vmcreatequeued'] = 'VM creation requested.';
$string['vmdeletequeued'] = 'VM deletion requested.';
$string['vmerror'] = 'There was a problem creating your virtual machine. An administrator has been notified.';
$string['vmpending'] = 'Your virtual machine is being created. Please check back in a few minutes.';

// Initial snapshot / reset feature.
$string['confirmreset'] = 'Reset the VM to its initial state? All your work on this VM will be permanently lost.';
$string['errorcannotdeleteinitial'] = 'The initial snapshot is protected and cannot be deleted.';
$string['errorreservedname'] = 'This snapshot name is reserved. Please choose another one.';
$string['resetqueued'] = 'Reset started in the background. The VM will be restored and restarted.';
$string['resetvm'] = 'Reset the VM';
$string['resetvm_help'] = 'Restores the VM to its initial state (useful if it no longer boots). Your changes will be lost.';

// M3 - integrated console.
$string['console_authfailed'] = 'Console authentication failed.';
$string['console_connected'] = 'Connected';
$string['console_connecting'] = 'Connecting...';
$string['console_ctrlaltdel'] = 'Ctrl+Alt+Del';
$string['console_disconnected'] = 'Disconnected';
$string['console_title'] = 'Console - {$a}';
$string['consolewspath'] = 'Console websocket path';
$string['consolewspath_desc'] = 'Same-origin path that your web server reverse-proxies to the Proxmox vncwebsocket endpoint (injecting the API token). Must match your web server configuration. Default: /pvews';
$string['errorconsoledisabled'] = 'The integrated console is disabled.';
$string['openconsole'] = 'Open console';

// Per-VM password.
$string['field_password'] = 'Password';
$string['privacy:metadata:local_proxmoxvm:cipassword'] = 'The VM password (stored encrypted).';
$string['setpassword'] = 'Set a unique password per VM';
$string['setpassword_desc'] = 'On creation, set a unique random password via cloud-init (replaces the template default) and show it to the student. Requires cloud-init templates with a default user (ciuser) and SSH password authentication enabled in the guest.';
$string['showpassword'] = 'Show password';

// Cohort access switch.
$string['accessblocked'] = 'Access blocked';
$string['accessblocked_student'] = 'Access to your virtual machine is currently closed by your teacher. It will be available again once your teacher reopens it.';
$string['accessblockedsince'] = 'since {$a}';
$string['accessopen'] = 'Access open';
$string['blockaccess'] = 'Block access';
$string['cohortaccess'] = 'VM access per cohort';
$string['cohortaccess_desc'] = 'Blocking a cohort prevents its members from seeing, controlling or opening the console of their VMs from Moodle, and shuts their personal VMs down (they are kept stopped while access is blocked). Course VMs are not concerned: they follow their course\'s switch. Restoring access leaves the VMs stopped: students start them again from their page.';
$string['cohortblocked'] = 'Access blocked for {$a}. Its VMs are being shut down in the background.';
$string['cohortunblocked'] = 'Access restored for {$a}. Students can start their VMs again.';
$string['col_access'] = 'Access';
$string['col_cohort'] = 'Cohort';
$string['col_members'] = 'Members';
$string['col_vms'] = 'VMs';
$string['confirmblockcohort'] = 'Block VM access for cohort "{$a->name}"? Its members will no longer be able to use their VMs from Moodle, and all their personal VMs will be shut down ({$a->running} currently running). Their course VMs are not concerned.';
$string['nocohortsenabled'] = 'No provisioning cohort is selected in the plugin settings.';
$string['task_poweroff'] = 'Shut down a Proxmox VM (access closed)';
$string['unblockaccess'] = 'Restore access';
$string['vmsrunning'] = '{$a->running} running / {$a->total}';

// Course VMs.
$string['accessclosed'] = 'Access closed';
$string['accessclosed_disabled'] = 'The VMs of this course have been disabled by your teacher.';
$string['accessclosed_error'] = 'This VM is not available right now. {$a}';
$string['accessclosed_exam'] = 'This VM is closed during the evaluation in progress: only the VM of the evaluated course is available.';
$string['accessclosed_hours'] = 'This course VM is only available during your class hours.';
$string['accessclosed_hours_next'] = 'This course VM is only available during your class hours. Next opening: {$a}.';
$string['accessclosed_switchoff'] = 'This course VM is not open right now: your teacher opens it for the sessions that use it.';
$string['accessopen_until'] = 'Available until {$a}: the VM will then be shut down automatically. Save your work before.';
$string['accessreason_cohort'] = 'Cohort blocked';
$string['accessreason_disabled'] = 'Course VMs disabled';
$string['accessreason_exam'] = 'Evaluation mode';
$string['accessreason_hours'] = 'Outside class hours';
$string['accessreason_switchoff'] = 'Access closed';
$string['accessuntil'] = 'until {$a}';
$string['confirmdisablecoursevms'] = 'Disable the VMs of this course? The {$a} course VMs of the students will be permanently deleted in Proxmox, with all their content.';
$string['confirmresetallcoursevms'] = 'Reset every VM of this course to its initial state? All the students\' work on these VMs will be permanently lost.';
$string['confirmresetcoursevm'] = 'Reset the course VM of {$a} to its initial state? All their work on this VM will be permanently lost.';
$string['courseaccess'] = 'Access to the course VMs';
$string['courseaccess_closedmsg'] = 'Access closed. The course VMs are being shut down in the background.';
$string['courseaccess_editslots'] = 'Manage class hours';
$string['courseaccess_hourserror'] = 'Could not read the class hours ({$a}): the VMs stay closed for safety.';
$string['courseaccess_noplugin'] = 'The Class hours plugin (local_classhours) is not installed: the switch alone decides access.';
$string['courseaccess_noslots'] = 'No class slot is configured for this course: the switch alone decides access.';
$string['courseaccess_off'] = 'Closed';
$string['courseaccess_on'] = 'Open';
$string['courseaccess_opencount'] = 'VMs available right now: {$a->open} / {$a->total}';
$string['courseaccess_openedmsg'] = 'Access open. The VMs open and start during the students\' class hours.';
$string['courseaccess_slotnext'] = 'Next slot: {$a}.';
$string['courseaccess_slotnone'] = 'No slot in the next 60 days.';
$string['courseaccess_slotnow'] = 'Slot in progress (at least one group) until {$a}, grace included.';
$string['courseaccess_switch'] = 'Access switch';
$string['courseaccess_turnoff'] = 'Close access';
$string['courseaccess_turnon'] = 'Open access';
$string['courseaccess_withslots'] = 'Class hours apply: with the switch open, each student can only use their VM during their slots (groups, holidays, exceptional openings and grace included). The VMs start when the slot begins and shut down when it ends.';
$string['coursetemplates'] = 'Templates of the course VMs';
$string['coursetemplates_custom'] = 'The VMs of this course are clones of a course-specific template (set by an administrator).';
$string['coursetemplates_desc'] = 'Leave empty to clone the global templates of the plugin. Otherwise, one line per node, in the same format as the global setting: <code>node|templatevmid|storage</code> (the least loaded node is chosen). Only applies to VMs created afterwards: a reset keeps the original template.';
$string['coursetemplates_global'] = 'The VMs of this course are clones of the global templates.';
$string['coursevmof'] = 'Course VM of';
$string['coursevms'] = 'Course VMs';
$string['coursevms_createmissing'] = 'Create the missing VMs';
$string['coursevms_disable'] = 'Disable and delete the course VMs';
$string['coursevms_disable_desc'] = 'Permanently deletes every VM of this course (at the end of the year, for example).';
$string['coursevms_disabledmsg'] = 'Course VMs disabled: {$a} VM deletion(s) queued.';
$string['coursevms_enable'] = 'Enable course VMs';
$string['coursevms_enabledmsg'] = 'Course VMs enabled: {$a} VM creation(s) queued.';
$string['coursevms_intro'] = 'Every student of the course gets a VM of its own for this course, separate from their personal VM (for evaluated labs, for example). It is only available while access is open, and only during class hours if the course has some. The cohort switch does not apply to it.';
$string['coursevms_list'] = 'Students\' VMs';
$string['coursevms_maintenance'] = 'Reset and deletion';
$string['coursevms_missing'] = '{$a} student(s) do not have a course VM yet.';
$string['coursevms_resetall'] = 'Reset all VMs';
$string['coursevms_resetall_desc'] = 'Puts every VM of the course back to its initial state, before a new evaluated lab for example. The students\' work on these VMs is lost.';
$string['coursevms_resetmsg'] = '{$a} reset(s) started in the background.';
$string['coursevms_statusnote'] = 'Power and IP: last known values, refreshed every 5 minutes.';
$string['coursevms_syncedmsg'] = '{$a->created} VM creation(s) and {$a->removed} deletion(s) queued.';
$string['coursevms_willcreate'] = '{$a} student(s) will get a course VM, created in the background by cron. Students enrolled later get one automatically.';
$string['errornodemap'] = 'Invalid templates: every line must use the node|templatevmid|storage format.';
$string['exammode'] = 'Evaluation mode';
$string['exammode_desc'] = 'While a student\'s course VM is open, all their other VMs (personal, extra, other courses\' VMs) are closed and shut down. They reopen when the course VM closes: personal VMs stay stopped (the student starts them again from their page), a VM of another course restarts if its own access is open.';
$string['exammode_label'] = 'Close the students\' other VMs while their course VM is open';
$string['origin_course'] = 'Course VM';
$string['privacy:metadata:local_proxmoxvm:courseid'] = 'The course a course VM belongs to.';
$string['proxmoxvm:coursevm'] = 'Get a course VM in the courses that enable them';
$string['proxmoxvm:managecourse'] = 'Manage the course VMs of a course (access, evaluation mode, reset)';
$string['task_accesssync'] = 'Apply the VM access rules (class hours, switches)';
$string['task_poweron'] = 'Start a course VM when its access opens';

// Lab verification.
$string['col_traces'] = 'Inspections';
$string['coursevm_nosnapshots'] = 'Snapshots, restore and reset are not available on a course VM: your teacher resets it if needed.';
$string['coursevm_nosnapshots_note'] = 'Course VM: no snapshot, restore or reset. Ask your teacher if the VM no longer works.';
$string['coursevm_traced_note'] = 'The commands run on this VM are recorded, and its state is checked when your lab work is marked (the VM may be started automatically for that, without being opened to you).';
$string['erroragent'] = 'QEMU guest agent: {$a}';
$string['erroragenttimeout'] = 'The command run through the QEMU guest agent did not finish in time.';
$string['errorinspect'] = 'The inspection of the VM failed: {$a}';
$string['labverify'] = 'Lab verification';
$string['labverify_desc'] = 'When on, the AI correction of the assignments (and the teachers, from the Inspections column) can inspect the students\' course VMs through the QEMU guest agent: commands typed with their time, sudo, packages installed, logins, services, modified files, plus the checks written in each assignment, which run as root in the VM. A stopped VM is started for the inspection without being opened to the student, then shut down again. The students are told on their VM page, and every inspection is logged.';
$string['labverify_installkit'] = 'Install or update the traceability kit';
$string['labverify_installkit_desc'] = 'The kit times and logs every command typed in a shell of the VM (root included). Installed now in the running VMs, at their next start in the others.';
$string['labverify_kitcount'] = 'Traceability kit up to date in {$a->ok} VM(s) out of {$a->total}.';
$string['labverify_kitmissing'] = 'Kit missing or outdated';
$string['labverify_kitok'] = 'Kit up to date';
$string['labverify_kitqueued'] = 'Kit installation queued for {$a} VM(s).';
$string['labverify_label'] = 'Allow the inspection of the course VMs for the correction';
$string['labverify_off'] = 'Lab verification is not enabled in this course (see the course VMs page).';
$string['labverify_savedmsg'] = 'Changes saved. Kit installation queued for {$a} VM(s).';
$string['maxwake'] = 'VMs started at once for inspections';
$string['maxwake_desc'] = 'A stopped course VM is started for its inspection, then shut down. This caps how many are started at the same time; the other inspections wait.';
$string['privacy:metadata:local_proxmoxvm_trace'] = 'Inspections of the course VMs (lab verification): what was read in the student\'s VM.';
$string['privacy:metadata:local_proxmoxvm_trace:courseid'] = 'The course of the inspected VM.';
$string['privacy:metadata:local_proxmoxvm_trace:payload'] = 'The result of the inspection: commands typed, logins, services, modified files and output of the teacher\'s checks.';
$string['privacy:metadata:local_proxmoxvm_trace:timecollected'] = 'When the inspection took place.';
$string['privacy:metadata:local_proxmoxvm_trace:userid'] = 'The student whose VM was inspected.';
$string['settings_verify'] = 'Lab verification';
$string['settings_verify_desc'] = 'Inspection of the course VMs through the QEMU guest agent, enabled course by course on the course VMs page. The API token needs VM.Monitor (Proxmox VE 8 and earlier) or VM.GuestAgent.Audit and VM.GuestAgent.Unrestricted (Proxmox VE 9).';
$string['task_inspectvm'] = 'Inspect a course VM';
$string['task_installtrace'] = 'Install the traceability kit in a course VM';
$string['trace_check'] = 'Check';
$string['trace_check_skipped'] = 'Not run';
$string['trace_check_timeout'] = 'Timed out';
$string['trace_checks'] = 'Checks';
$string['trace_collected'] = 'Date';
$string['trace_detail'] = 'Inspection of {$a}';
$string['trace_errors'] = 'Collector errors ({$a})';
$string['trace_event'] = 'Event';
$string['trace_exitcode'] = 'Exit code';
$string['trace_files'] = 'Files modified in the window ({$a})';
$string['trace_flag_files_truncated'] = 'Too many modified files: list truncated';
$string['trace_flag_history_devnull'] = 'Shell history sent to /dev/null for';
$string['trace_flag_history_disabled'] = 'Shell history switched off in';
$string['trace_flag_journal_volatile'] = 'Non-persistent journal: logs before the last start are lost';
$string['trace_flag_no_journalctl'] = 'No systemd journal';
$string['trace_flag_output_truncated'] = 'Inspection output truncated';
$string['trace_flag_tptrace_missing'] = 'Traceability kit missing';
$string['trace_flags'] = 'Points to note';
$string['trace_hist_inwindow'] = 'In the window';
$string['trace_hist_lines'] = 'Commands';
$string['trace_hist_missing'] = 'missing';
$string['trace_hist_timed'] = 'Timed';
$string['trace_hist_untimed'] = 'Untimed';
$string['trace_histories'] = 'Shell histories';
$string['trace_hostname'] = 'Host name';
$string['trace_initiator'] = 'Asked by';
$string['trace_inspectnow'] = 'Inspect now';
$string['trace_inspectnow_desc'] = 'The inspection runs in the background within a few minutes (the VM is started if it is stopped, then shut down). Reload this page to see it.';
$string['trace_inspectqueued'] = 'Inspection queued.';
$string['trace_kind'] = 'Type';
$string['trace_kind_apt'] = 'Package';
$string['trace_kind_cmd'] = 'Command';
$string['trace_kind_f2b'] = 'fail2ban';
$string['trace_kind_login'] = 'Login';
$string['trace_kind_service'] = 'Service';
$string['trace_kind_sudo'] = 'sudo';
$string['trace_kit'] = 'Traceability kit';
$string['trace_kit_none'] = 'Not installed';
$string['trace_kit_version'] = 'Version {$a}';
$string['trace_noagent'] = 'The QEMU guest agent of the VM does not answer.';
$string['trace_noevents'] = 'Nothing recorded in the window.';
$string['trace_os'] = 'System';
$string['trace_output'] = 'Output';
$string['trace_owner'] = 'Owner';
$string['trace_path'] = 'Path';
$string['trace_pending'] = 'An inspection of this student is waiting to run.';
$string['trace_purpose'] = 'Purpose';
$string['trace_purpose_correction'] = 'Correction';
$string['trace_purpose_manual'] = 'Manual';
$string['trace_purpose_reset'] = 'Before reset';
$string['trace_sha256'] = 'SHA-256 fingerprint';
$string['trace_script'] = 'Analysis script';
$string['trace_shown'] = 'Shown below';
$string['trace_since_creation'] = 'Since the VM was created';
$string['trace_since_days'] = 'Last {$a} day(s)';
$string['trace_size'] = 'Size';
$string['trace_stat_dropped_apt'] = 'Package events left out (cap)';
$string['trace_stat_dropped_cmd'] = 'Commands left out (cap)';
$string['trace_stat_dropped_f2b'] = 'fail2ban events left out (cap)';
$string['trace_stat_dropped_login'] = 'Logins left out (cap)';
$string['trace_stat_dropped_service'] = 'Service events left out (cap)';
$string['trace_stat_dropped_sudo'] = 'sudo events left out (cap)';
$string['trace_stat_ssh_failed'] = 'Failed SSH logins';
$string['trace_status'] = 'Status';
$string['trace_status_busy'] = 'Busy, retried later';
$string['trace_status_disabled'] = 'Verification off';
$string['trace_status_error'] = 'Error';
$string['trace_status_noagent'] = 'Agent not answering';
$string['trace_status_novm'] = 'No ready course VM';
$string['trace_status_ok'] = 'OK';
$string['trace_status_stopped'] = 'VM stopped';
$string['trace_time'] = 'Time';
$string['trace_timeline'] = 'Timeline ({$a} events)';
$string['trace_untimed'] = 'Untimed history lines ({$a})';
$string['trace_users'] = 'Accounts';
$string['trace_view'] = 'View';
$string['trace_vm'] = 'VM';
$string['trace_window'] = 'Window';
$string['trace_woke'] = 'VM started for the inspection';
$string['traceretentiondays'] = 'Inspection log retention (days)';
$string['traceretentiondays_desc'] = 'Inspections older than this are deleted (0 = keep them). The AI correction keeps its own copy of what it used with the grade.';
$string['traces'] = 'Inspections';
$string['traces_back'] = '← Back to the course VMs';
$string['traces_count'] = '{$a} inspection(s)';
$string['traces_intro'] = 'What was read in the student\'s course VM at each inspection: commands typed with their time, sudo, packages, logins, services, modified files, and the output of the checks. The student, root in their VM, could alter what it contains: read it as a clue, not as proof.';
$string['traces_list'] = 'Inspections';
$string['traces_none'] = 'No inspection yet.';
$string['traces_of'] = 'Inspections of {$a}\'s course VM';
