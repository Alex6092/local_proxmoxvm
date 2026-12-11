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

use local_proxmoxvm\trace\api as trace_api;

defined('MOODLE_INTERNAL') || die();

/**
 * Adhoc task: inspection of a course VM asked by a teacher from the
 * inspections page (trace only, no checks). Started if stopped.
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class inspect_vm extends \core\task\adhoc_task {

    /** Retry delay while no wake slot is free. */
    const BUSY_RETRY = 60;

    /**
     * @return string
     */
    public function get_name(): string {
        return get_string('task_inspectvm', 'local_proxmoxvm');
    }

    public function execute(): void {
        $data = $this->get_custom_data();
        if (empty($data->courseid) || empty($data->userid)) {
            return;
        }
        $result = trace_api::inspect((int) $data->courseid, (int) $data->userid, (int) ($data->from ?? 0),
            time(), [], true, 'manual:' . (int) ($data->requestedby ?? 0), trace_api::PURPOSE_MANUAL);
        mtrace('local_proxmoxvm inspection: ' . $result['status'] . ($result['message'] ? ' ' . $result['message'] : ''));

        if ($result['status'] === trace_api::STATUS_BUSY && time() - (int) ($data->queued ?? 0) < 2 * HOURSECS) {
            $task = new self();
            $task->set_custom_data($data);
            $task->set_next_run_time(time() + self::BUSY_RETRY);
            \core\task\manager::queue_adhoc_task($task);
        }
    }
}
