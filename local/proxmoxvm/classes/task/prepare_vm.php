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

use local_proxmoxvm\prep\runner;

defined('MOODLE_INTERNAL') || die();

/**
 * Adhoc task: run a preparation script in one course VM (started for it if
 * stopped, then shut down again). While no wake slot is free, or the VM is
 * being inspected, the task queues itself again a minute later.
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class prepare_vm extends \core\task\adhoc_task {

    /**
     * @return string
     */
    public function get_name(): string {
        return get_string('task_preparevm', 'local_proxmoxvm');
    }

    public function execute(): void {
        $data = $this->get_custom_data();
        if (empty($data->runid)) {
            return;
        }
        $delay = runner::execute_run((int) $data->runid);
        if ($delay > 0) {
            $task = new self();
            $task->set_custom_data(['runid' => (int) $data->runid]);
            $task->set_next_run_time(time() + $delay);
            \core\task\manager::queue_adhoc_task($task);
        }
    }
}
