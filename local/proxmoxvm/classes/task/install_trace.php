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
 * Adhoc task: install or update the traceability kit in a running course VM.
 * A stopped VM gets it at its next start (see vm_manager::do_poweron()).
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class install_trace extends \core\task\adhoc_task {

    /**
     * @return string
     */
    public function get_name(): string {
        return get_string('task_installtrace', 'local_proxmoxvm');
    }

    public function execute(): void {
        $data = $this->get_custom_data();
        if (empty($data->recordid)) {
            return;
        }
        // Throws while the guest agent does not answer: the task is retried.
        trace_api::install_kit((int) $data->recordid);
    }
}
