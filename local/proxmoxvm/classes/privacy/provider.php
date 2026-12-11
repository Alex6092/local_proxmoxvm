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

namespace local_proxmoxvm\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_proxmoxvm\prep\runner;
use local_proxmoxvm\trace\api as trace_api;
use local_proxmoxvm\vm_manager;

defined('MOODLE_INTERNAL') || die();

/**
 * Privacy provider for local_proxmoxvm.
 *
 * VM ownership records are stored at system context.
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {

    /**
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_proxmoxvm', [
            'userid'      => 'privacy:metadata:local_proxmoxvm:userid',
            'vmid'        => 'privacy:metadata:local_proxmoxvm:vmid',
            'node'        => 'privacy:metadata:local_proxmoxvm:node',
            'ipaddress'   => 'privacy:metadata:local_proxmoxvm:ipaddress',
            'cipassword'  => 'privacy:metadata:local_proxmoxvm:cipassword',
            'courseid'    => 'privacy:metadata:local_proxmoxvm:courseid',
            'timecreated' => 'privacy:metadata:local_proxmoxvm:timecreated',
        ], 'privacy:metadata:local_proxmoxvm');

        $collection->add_external_location_link('proxmox', [
            'username' => 'privacy:metadata:proxmox:username',
        ], 'privacy:metadata:proxmox');

        $collection->add_database_table(trace_api::TABLE, [
            'userid'        => 'privacy:metadata:local_proxmoxvm_trace:userid',
            'courseid'      => 'privacy:metadata:local_proxmoxvm_trace:courseid',
            'payload'       => 'privacy:metadata:local_proxmoxvm_trace:payload',
            'timecollected' => 'privacy:metadata:local_proxmoxvm_trace:timecollected',
        ], 'privacy:metadata:local_proxmoxvm_trace');

        $collection->add_database_table(runner::RUNS, [
            'userid'      => 'privacy:metadata:local_proxmoxvm_preprun:userid',
            'launchedby'  => 'privacy:metadata:local_proxmoxvm_preprun:launchedby',
            'output'      => 'privacy:metadata:local_proxmoxvm_preprun:output',
            'timecreated' => 'privacy:metadata:local_proxmoxvm_preprun:timecreated',
        ], 'privacy:metadata:local_proxmoxvm_preprun');

        $collection->add_database_table(runner::SCRIPTS, [
            'usermodified' => 'privacy:metadata:local_proxmoxvm_prepscript:usermodified',
        ], 'privacy:metadata:local_proxmoxvm_prepscript');

        return $collection;
    }

    /**
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $contextlist = new contextlist();
        if (vm_manager::get_user_vms($userid) || $DB->record_exists(trace_api::TABLE, ['userid' => $userid])
                || $DB->record_exists_select(runner::RUNS, 'userid = ? OR launchedby = ?', [$userid, $userid])
                || $DB->record_exists(runner::SCRIPTS, ['usermodified' => $userid])) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \context_system) {
            $userlist->add_from_sql('userid', "SELECT userid FROM {local_proxmoxvm}", []);
            $userlist->add_from_sql('userid', "SELECT userid FROM {local_proxmoxvm_trace}", []);
            $userlist->add_from_sql('userid', "SELECT userid FROM {local_proxmoxvm_preprun}", []);
            $userlist->add_from_sql('launchedby', "SELECT launchedby FROM {local_proxmoxvm_preprun} WHERE launchedby > 0", []);
            $userlist->add_from_sql('usermodified', "SELECT usermodified FROM {local_proxmoxvm_prepscript} "
                . "WHERE usermodified > 0", []);
        }
    }

    /**
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        if (!in_array(CONTEXT_SYSTEM, $contextlist->get_contextlevels())) {
            return;
        }
        $userid = $contextlist->get_user()->id;
        $records = $DB->get_records('local_proxmoxvm', ['userid' => $userid]);
        $data = [];
        foreach ($records as $record) {
            $data[] = (object) [
                'vmid'        => $record->vmid,
                'node'        => $record->node,
                'name'        => $record->name,
                'status'      => $record->status,
                'ipaddress'   => $record->ipaddress,
                'origin'      => $record->origin,
                'courseid'    => $record->courseid,
                'timecreated' => $record->timecreated ? userdate($record->timecreated) : '',
            ];
        }
        if ($data) {
            writer::with_context(\context_system::instance())->export_data(
                [get_string('pluginname', 'local_proxmoxvm')],
                (object) ['vms' => $data]
            );
        }

        // Lab inspections: what was read in the course VM, and the checks.
        $traces = [];
        foreach ($DB->get_records(trace_api::TABLE, ['userid' => $userid], 'timecollected ASC', 'id') as $row) {
            $trace = trace_api::get_trace((int) $row->id);
            if ($trace) {
                $traces[] = (object) [
                    'courseid'      => $trace['row']->courseid,
                    'purpose'       => $trace['row']->purpose,
                    'status'        => $trace['row']->status,
                    'timecollected' => userdate($trace['row']->timecollected),
                    'result'        => $trace['result'],
                ];
            }
        }
        if ($traces) {
            writer::with_context(\context_system::instance())->export_data(
                [get_string('pluginname', 'local_proxmoxvm'), get_string('traces', 'local_proxmoxvm')],
                (object) ['inspections' => $traces]
            );
        }

        // VM preparation: scripts run in the user's course VMs, scripts
        // launched or saved by the user (teacher).
        $runs = [];
        foreach ($DB->get_records(runner::RUNS, ['userid' => $userid], 'timecreated ASC') as $run) {
            $runs[] = (object) [
                'courseid'     => $run->courseid,
                'script'       => $run->scriptname,
                'status'       => $run->status,
                'exitcode'     => $run->exitcode,
                'snapshot'     => $run->snapshotname,
                'timecreated'  => userdate($run->timecreated),
                'timefinished' => $run->timefinished ? userdate($run->timefinished) : '',
                'output'       => $run->output,
            ];
        }
        $launched = [];
        foreach ($DB->get_records(runner::RUNS, ['launchedby' => $userid], 'timecreated ASC') as $run) {
            $launched[] = (object) [
                'courseid'    => $run->courseid,
                'script'      => $run->scriptname,
                'sha256'      => $run->sha256,
                'vmid'        => $run->vmid,
                'timecreated' => userdate($run->timecreated),
            ];
        }
        $scripts = [];
        foreach ($DB->get_records(runner::SCRIPTS, ['usermodified' => $userid], 'timemodified ASC') as $script) {
            $scripts[] = (object) [
                'courseid'     => $script->courseid,
                'name'         => $script->name,
                'sha256'       => $script->sha256,
                'timemodified' => userdate($script->timemodified),
            ];
        }
        if ($runs || $launched || $scripts) {
            writer::with_context(\context_system::instance())->export_data(
                [get_string('pluginname', 'local_proxmoxvm'), get_string('prep', 'local_proxmoxvm')],
                (object) ['preparedvms' => $runs, 'launched' => $launched, 'scripts' => $scripts]
            );
        }
    }

    /**
     * Remove a user from the preparation data: runs in their VMs are deleted,
     * the scripts they launched or saved lose their name.
     *
     * @param array $userids
     */
    protected static function delete_preparation_data(array $userids): void {
        global $DB;
        if (!$userids) {
            return;
        }
        list($insql, $params) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $DB->delete_records_select(runner::RUNS, "userid $insql", $params);
        $DB->set_field_select(runner::RUNS, 'launchedby', 0, "launchedby $insql", $params);
        $DB->set_field_select(runner::SCRIPTS, 'usermodified', 0, "usermodified $insql", $params);
    }

    /**
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context instanceof \context_system) {
            $DB->delete_records('local_proxmoxvm');
            $DB->delete_records(trace_api::TABLE);
            $DB->delete_records(runner::RUNS);
            $DB->set_field(runner::SCRIPTS, 'usermodified', 0);
        }
    }

    /**
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        if (in_array(CONTEXT_SYSTEM, $contextlist->get_contextlevels())) {
            $DB->delete_records('local_proxmoxvm', ['userid' => $contextlist->get_user()->id]);
            $DB->delete_records(trace_api::TABLE, ['userid' => $contextlist->get_user()->id]);
            self::delete_preparation_data([(int) $contextlist->get_user()->id]);
        }
    }

    /**
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        if (!($context instanceof \context_system)) {
            return;
        }
        $userids = $userlist->get_userids();
        if (!$userids) {
            return;
        }
        list($insql, $params) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $DB->delete_records_select('local_proxmoxvm', "userid $insql", $params);
        $DB->delete_records_select(trace_api::TABLE, "userid $insql", $params);
        self::delete_preparation_data($userids);
    }
}
