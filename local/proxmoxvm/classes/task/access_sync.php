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

use local_proxmoxvm\vm_access;

defined('MOODLE_INTERNAL') || die();

/**
 * Scheduled task (every minute): follow the access rules over time. Course
 * VMs are started when a class slot begins and stopped when it ends (grace
 * included); evaluation mode closes and reopens the students' other VMs.
 *
 * DB work and adhoc tasks only: the Proxmox calls are made by the poweron_vm
 * and poweroff_vm tasks.
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access_sync extends \core\task\scheduled_task {

    /**
     * @return string
     */
    public function get_name(): string {
        return get_string('task_accesssync', 'local_proxmoxvm');
    }

    public function execute(): void {
        $stats = vm_access::apply();
        if (array_sum($stats)) {
            mtrace('local_proxmoxvm access: ' . json_encode($stats));
        }
    }
}
