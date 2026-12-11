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

namespace local_proxmoxvm\event;

use local_proxmoxvm\cohort_access;
use local_proxmoxvm\course_vm;
use local_proxmoxvm\trace\api as trace_api;
use local_proxmoxvm\vm_manager;

defined('MOODLE_INTERNAL') || die();

/**
 * Event observers. Each handler only does fast DB work (creating a record and
 * queuing a task) and never throws, to avoid disturbing the triggering action.
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {

    /**
     * A user was added to a cohort: provision a VM if that cohort is enabled.
     *
     * @param \core\event\cohort_member_added $event
     */
    public static function cohort_member_added(\core\event\cohort_member_added $event): void {
        try {
            if (!self::cohort_is_enabled((int) $event->objectid)) {
                return;
            }
            vm_manager::request_provision((int) $event->relateduserid, vm_manager::ORIGIN_AUTO);
        } catch (\Throwable $e) {
            debugging('local_proxmoxvm cohort_member_added: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * A user was removed from a cohort: deprovision their automatic VM if they
     * are no longer in any enabled cohort.
     *
     * @param \core\event\cohort_member_removed $event
     */
    public static function cohort_member_removed(\core\event\cohort_member_removed $event): void {
        try {
            if (!self::cohort_is_enabled((int) $event->objectid)) {
                return;
            }
            $userid = (int) $event->relateduserid;
            if (self::user_in_any_enabled_cohort($userid)) {
                return;
            }
            $vm = vm_manager::get_user_auto_vm($userid);
            if ($vm) {
                vm_manager::request_deprovision((int) $vm->id);
            }
        } catch (\Throwable $e) {
            debugging('local_proxmoxvm cohort_member_removed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * A user was deleted: deprovision all of their VMs (safety net).
     *
     * @param \core\event\user_deleted $event
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        global $DB;
        try {
            foreach (vm_manager::get_user_vms((int) $event->objectid) as $vm) {
                vm_manager::request_deprovision((int) $vm->id);
            }
            $DB->delete_records(trace_api::TABLE, ['userid' => (int) $event->objectid]);
        } catch (\Throwable $e) {
            debugging('local_proxmoxvm user_deleted: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    // -- Course VMs. ----------------------------------------------------------

    /**
     * A user was enrolled, or their enrolment changed (e.g. reactivated):
     * create their course VM if the course enables them.
     *
     * @param \core\event\base $event user_enrolment_created|user_enrolment_updated
     */
    public static function user_enrolment_changed(\core\event\base $event): void {
        try {
            if (!empty($event->courseid) && !empty($event->relateduserid)) {
                course_vm::sync_user((int) $event->courseid, (int) $event->relateduserid);
            }
        } catch (\Throwable $e) {
            debugging('local_proxmoxvm user_enrolment_changed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * A role was assigned in a course (often right after the enrolment).
     *
     * @param \core\event\role_assigned $event
     */
    public static function role_assigned(\core\event\role_assigned $event): void {
        try {
            if ((int) $event->contextlevel === CONTEXT_COURSE && !empty($event->relateduserid)) {
                course_vm::sync_user((int) $event->contextinstanceid, (int) $event->relateduserid);
            }
        } catch (\Throwable $e) {
            debugging('local_proxmoxvm role_assigned: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * A user was unenrolled: delete their course VM (unless still enrolled
     * through another method).
     *
     * @param \core\event\user_enrolment_deleted $event
     */
    public static function user_enrolment_deleted(\core\event\user_enrolment_deleted $event): void {
        try {
            course_vm::user_unenrolled((int) $event->courseid, (int) $event->relateduserid);
        } catch (\Throwable $e) {
            debugging('local_proxmoxvm user_enrolment_deleted: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * A course was deleted: delete its course VMs and settings.
     *
     * @param \core\event\course_deleted $event
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        try {
            course_vm::course_deleted((int) $event->objectid);
        } catch (\Throwable $e) {
            debugging('local_proxmoxvm course_deleted: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    // -- Helpers. -------------------------------------------------------------

    /**
     * @param int $cohortid
     * @return bool
     */
    protected static function cohort_is_enabled(int $cohortid): bool {
        return cohort_access::is_cohort_enabled($cohortid);
    }

    /**
     * Whether the user is still a member of any enabled cohort.
     *
     * @param int $userid
     * @return bool
     */
    protected static function user_in_any_enabled_cohort(int $userid): bool {
        global $DB;
        $enabled = cohort_access::get_enabled_cohorts();
        if (empty($enabled)) {
            return false;
        }
        list($insql, $params) = $DB->get_in_or_equal($enabled, SQL_PARAMS_NAMED);
        $params['userid'] = $userid;
        return $DB->record_exists_select(
            'cohort_members',
            "userid = :userid AND cohortid $insql",
            $params
        );
    }
}
