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

namespace local_proxmoxvm;

use local_proxmoxvm\proxmox\node_selector;

defined('MOODLE_INTERNAL') || die();

/**
 * Course VMs: one extra VM per student of a course (e.g. for evaluated labs),
 * separate from their personal VM, with its own access rule (see vm_access).
 *
 * Students = active enrolled users with local/proxmoxvm:coursevm in the course
 * (the student role by default). Their VM is created when the teacher enables
 * the feature, then on enrolment; it is deleted on unenrolment, when the
 * feature is disabled and when the course is deleted.
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_vm {

    /** @var string DB table of the per-course settings. */
    const TABLE = 'local_proxmoxvm_course';

    /** Capability that makes a participant receive a course VM. */
    const CAP_STUDENT = 'local/proxmoxvm:coursevm';

    // -- Settings. ------------------------------------------------------------

    /**
     * Settings of a course (defaults when the course never enabled them).
     *
     * @param int $courseid
     * @return \stdClass
     */
    public static function get_settings(int $courseid): \stdClass {
        global $DB;
        $row = $DB->get_record(self::TABLE, ['courseid' => $courseid]);
        if ($row) {
            return $row;
        }
        return (object) [
            'id'                => 0,
            'courseid'          => $courseid,
            'enabled'           => 0,
            'accessenabled'     => 0,
            'exammode'          => 0,
            'verifyenabled'     => 0,
            'nodemap'           => '',
            'timeaccesschanged' => 0,
            'timemodified'      => 0,
        ];
    }

    /**
     * @param int $courseid
     * @param array $fields
     * @return \stdClass Updated settings.
     */
    protected static function update_settings(int $courseid, array $fields): \stdClass {
        global $DB;
        $row = self::get_settings($courseid);
        foreach ($fields as $name => $value) {
            $row->$name = $value;
        }
        $row->timemodified = time();
        if (!empty($row->id)) {
            $DB->update_record(self::TABLE, $row);
        } else {
            unset($row->id);
            $row->id = $DB->insert_record(self::TABLE, $row);
        }
        return $row;
    }

    /**
     * @param int $courseid
     * @return bool
     */
    public static function is_enabled(int $courseid): bool {
        global $DB;
        return $DB->record_exists(self::TABLE, ['courseid' => $courseid, 'enabled' => 1]);
    }

    /**
     * @return int[]
     */
    public static function get_enabled_courseids(): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select(self::TABLE, 'courseid', 'enabled = 1'));
    }

    /**
     * Template map of the course, or null to use the global one.
     *
     * @param int $courseid
     * @return array|null
     */
    public static function get_node_map(int $courseid): ?array {
        $raw = trim((string) self::get_settings($courseid)->nodemap);
        return $raw === '' ? null : node_selector::parse_node_map($raw);
    }

    // -- Queries. -------------------------------------------------------------

    /**
     * All VM records of the course.
     *
     * @param int $courseid
     * @return \stdClass[]
     */
    public static function get_vms(int $courseid): array {
        global $DB;
        return $DB->get_records(vm_manager::TABLE, ['courseid' => $courseid], 'id ASC');
    }

    /**
     * The user's course VM (not being deleted), if any.
     *
     * @param int $courseid
     * @param int $userid
     * @return \stdClass|false
     */
    public static function get_user_vm(int $courseid, int $userid) {
        global $DB;
        $records = $DB->get_records_select(vm_manager::TABLE,
            'courseid = :courseid AND userid = :userid AND provisionstate <> :deleting',
            ['courseid' => $courseid, 'userid' => $userid, 'deleting' => vm_manager::STATE_DEPROVISIONING],
            'id ASC', '*', 0, 1);
        return $records ? reset($records) : false;
    }

    /**
     * Whether the user should have a course VM in this course.
     *
     * @param int $courseid
     * @param int $userid
     * @return bool
     */
    public static function is_eligible(int $courseid, int $userid): bool {
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        if (!$context) {
            return false;
        }
        // Role-based only ($doanything = false): a site admin enrolled as a
        // teacher does not get a course VM.
        return is_enrolled($context, $userid, '', true)
            && has_capability(self::CAP_STUDENT, $context, $userid, false);
    }

    /**
     * Students of the course who should have a course VM.
     *
     * @param int $courseid
     * @return int[]
     */
    public static function get_eligible_userids(int $courseid): array {
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        if (!$context) {
            return [];
        }
        $users = get_enrolled_users($context, self::CAP_STUDENT, 0, 'u.id', 'u.id', 0, 0, true);
        return array_map('intval', array_keys($users));
    }

    // -- Lifecycle. -----------------------------------------------------------

    /**
     * Enable course VMs and queue one VM per student.
     *
     * @param int $courseid
     * @return int Number of VMs queued.
     */
    public static function enable(int $courseid): int {
        self::update_settings($courseid, ['enabled' => 1]);
        return self::sync($courseid)['created'];
    }

    /**
     * Disable course VMs: close access and delete every course VM.
     *
     * @param int $courseid
     * @return int Number of VMs queued for deletion.
     */
    public static function disable(int $courseid): int {
        self::update_settings($courseid, ['enabled' => 0, 'accessenabled' => 0, 'timeaccesschanged' => time()]);
        $count = 0;
        foreach (self::get_vms($courseid) as $vm) {
            if ($vm->provisionstate !== vm_manager::STATE_DEPROVISIONING) {
                vm_manager::request_deprovision((int) $vm->id);
                $count++;
            }
        }
        // Evaluation mode lifted for these students.
        vm_access::apply();
        return $count;
    }

    /**
     * Create the missing VMs of the students, delete those of users who are
     * not enrolled anymore. Safety net run by the reconcile task.
     *
     * @param int $courseid
     * @return array{created: int, removed: int}
     */
    public static function sync(int $courseid): array {
        $stats = ['created' => 0, 'removed' => 0];
        if (!self::is_enabled($courseid)) {
            return $stats;
        }
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        if (!$context) {
            return $stats;
        }

        // Any enrolment, active or not: a suspended student keeps their VM.
        $enrolled = get_enrolled_users($context, '', 0, 'u.id', 'u.id', 0, 0, false);

        $existing = [];
        foreach (self::get_vms($courseid) as $vm) {
            if ($vm->provisionstate === vm_manager::STATE_DEPROVISIONING) {
                continue;
            }
            if (!isset($enrolled[$vm->userid])) {
                vm_manager::request_deprovision((int) $vm->id);
                $stats['removed']++;
                continue;
            }
            $existing[(int) $vm->userid] = true;
        }

        foreach (self::get_eligible_userids($courseid) as $userid) {
            if (!isset($existing[$userid])
                    && vm_manager::request_provision($userid, vm_manager::ORIGIN_COURSE, null, $courseid)) {
                $stats['created']++;
            }
        }
        return $stats;
    }

    /**
     * A user was enrolled or got a role: create their course VM if needed.
     *
     * @param int $courseid
     * @param int $userid
     */
    public static function sync_user(int $courseid, int $userid): void {
        if (!self::is_enabled($courseid) || !self::is_eligible($courseid, $userid)) {
            return;
        }
        if (!self::get_user_vm($courseid, $userid)) {
            vm_manager::request_provision($userid, vm_manager::ORIGIN_COURSE, null, $courseid);
        }
    }

    /**
     * A user lost an enrolment: delete their course VM unless they are still
     * enrolled through another method.
     *
     * @param int $courseid
     * @param int $userid
     */
    public static function user_unenrolled(int $courseid, int $userid): void {
        global $DB;
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        if ($context && is_enrolled($context, $userid, '', false)) {
            return;
        }
        $records = $DB->get_records(vm_manager::TABLE, ['courseid' => $courseid, 'userid' => $userid]);
        foreach ($records as $vm) {
            if ($vm->provisionstate !== vm_manager::STATE_DEPROVISIONING) {
                vm_manager::request_deprovision((int) $vm->id);
            }
        }
    }

    /**
     * The course was deleted: delete its VMs and settings.
     *
     * @param int $courseid
     */
    public static function course_deleted(int $courseid): void {
        global $DB;
        foreach (self::get_vms($courseid) as $vm) {
            if ($vm->provisionstate !== vm_manager::STATE_DEPROVISIONING) {
                vm_manager::request_deprovision((int) $vm->id);
            }
        }
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
        $DB->delete_records(trace\api::TABLE, ['courseid' => $courseid]);
        prep\runner::course_deleted($courseid);
    }

    // -- Teacher actions. -----------------------------------------------------

    /**
     * Turn the access switch on or off, and apply it at once.
     *
     * @param int $courseid
     * @param bool $open
     */
    public static function set_access(int $courseid, bool $open): void {
        self::update_settings($courseid, ['accessenabled' => (int) $open, 'timeaccesschanged' => time()]);
        vm_access::apply();
    }

    /**
     * Turn the evaluation mode on or off, and apply it at once.
     *
     * @param int $courseid
     * @param bool $on
     */
    public static function set_exammode(int $courseid, bool $on): void {
        self::update_settings($courseid, ['exammode' => (int) $on]);
        vm_access::apply();
    }

    /**
     * Turn lab verification on or off: when on, the AI correction may inspect
     * the students' course VMs (start them if needed, read their trace, run
     * the teachers' checks as root). Turning it on queues the installation of
     * the traceability kit in the running VMs; the others get it at their
     * next start.
     *
     * @param int $courseid
     * @param bool $on
     * @return int Number of kit installations queued.
     */
    public static function set_verify(int $courseid, bool $on): int {
        self::update_settings($courseid, ['verifyenabled' => (int) $on]);
        return $on ? self::install_kit_all($courseid) : 0;
    }

    /**
     * Queue the installation (or update) of the traceability kit in every
     * ready course VM that lacks it.
     *
     * @param int $courseid
     * @return int Number of installations queued.
     */
    public static function install_kit_all(int $courseid): int {
        $count = 0;
        foreach (self::get_vms($courseid) as $vm) {
            if ($vm->provisionstate === vm_manager::STATE_READY && trace\api::kit_outdated($vm)) {
                trace\api::request_kit_install((int) $vm->id);
                $count++;
            }
        }
        return $count;
    }

    /**
     * Set the course's template map (empty: global map). Applies to VMs
     * created afterwards only.
     *
     * @param int $courseid
     * @param string $raw node|template|storage lines.
     */
    public static function set_nodemap(int $courseid, string $raw): void {
        self::update_settings($courseid, ['nodemap' => trim($raw)]);
    }

    /**
     * Reset every ready course VM to its initial snapshot (background).
     *
     * @param int $courseid
     * @return int Number of resets queued.
     */
    public static function reset_all(int $courseid): int {
        $count = 0;
        foreach (self::get_vms($courseid) as $vm) {
            if ($vm->provisionstate === vm_manager::STATE_READY) {
                vm_manager::request_rollback((int) $vm->id, vm_manager::SNAPSHOT_INITIAL);
                $count++;
            }
        }
        return $count;
    }
}
