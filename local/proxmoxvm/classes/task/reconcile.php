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

namespace local_proxmoxvm\task;

use local_proxmoxvm\course_vm;
use local_proxmoxvm\prep\runner;
use local_proxmoxvm\trace\api as trace_api;
use local_proxmoxvm\vm_access;
use local_proxmoxvm\vm_manager;

defined('MOODLE_INTERNAL') || die();

/**
 * Scheduled task: create/delete the course VMs that enrolments call for
 * (safety net for the event observers), refresh cached status/IP for ready
 * VMs, and re-stop any running VM whose access is closed.
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reconcile extends \core\task\scheduled_task {

    /**
     * @return string
     */
    public function get_name(): string {
        return get_string('task_reconcile', 'local_proxmoxvm');
    }

    public function execute(): void {
        global $DB;

        if (!get_config('local_proxmoxvm', 'apihost') || !get_config('local_proxmoxvm', 'tokenid')) {
            return;
        }

        foreach (course_vm::get_enabled_courseids() as $courseid) {
            try {
                $stats = course_vm::sync($courseid);
                if ($stats['created'] || $stats['removed']) {
                    mtrace("local_proxmoxvm course {$courseid}: " . json_encode($stats));
                }
            } catch (\Throwable $e) {
                mtrace("local_proxmoxvm course {$courseid} sync failed: " . $e->getMessage());
            }
        }

        // Closed VMs must stay stopped, even if restarted outside Moodle (node
        // reboot with onboot, Proxmox UI...).
        $access = new vm_access();
        $records = $DB->get_records(vm_manager::TABLE, ['provisionstate' => vm_manager::STATE_READY]);
        foreach ($records as $record) {
            vm_manager::refresh_status($record);
            if (($record->status ?? '') === 'running' && !$access->is_open($record)
                    && !vm_manager::is_held($record)) {
                vm_manager::request_poweroff((int) $record->id);
            }
        }

        // Lab verification: inspections older than the retention period.
        try {
            $purged = trace_api::purge();
            if ($purged) {
                mtrace("local_proxmoxvm: {$purged} old lab inspection(s) deleted.");
            }
        } catch (\Throwable $e) {
            mtrace('local_proxmoxvm trace purge failed: ' . $e->getMessage());
        }

        // VM preparation: runs older than the same retention period.
        try {
            $purged = runner::purge();
            if ($purged) {
                mtrace("local_proxmoxvm: {$purged} old VM preparation run(s) deleted.");
            }
        } catch (\Throwable $e) {
            mtrace('local_proxmoxvm preparation purge failed: ' . $e->getMessage());
        }
    }
}
