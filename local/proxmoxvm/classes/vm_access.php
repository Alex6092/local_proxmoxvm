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

defined('MOODLE_INTERNAL') || die();

/**
 * Who may use which VM, right now.
 *
 * - Personal VM (automatic or extra, courseid = 0): closed while one of the
 *   owner's provisioning cohorts is blocked (cohort_access).
 * - Course VM (courseid > 0): open when the course enables course VMs, the
 *   teacher's switch is on AND, if the course has class hours
 *   (local_classhours), the student is in one of their slots (grace
 *   included). The cohort switch does not apply to course VMs.
 * - Evaluation mode of a course: while a student's course VM of that course
 *   is open, all of their OTHER VMs are closed.
 *
 * A closed VM shows only its name and the reason to its owner (no IP, no
 * controls, no console) and is kept stopped (see apply()).
 *
 * One instance answers for one instant and memoises its lookups: build one
 * per request or per task run.
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class vm_access {

    /** Closed: one of the owner's provisioning cohorts is blocked. */
    const REASON_COHORT = 'cohort';
    /** Closed: evaluation in progress in another course. */
    const REASON_EXAM = 'exam';
    /** Closed: course VMs are not enabled in the course anymore. */
    const REASON_DISABLED = 'disabled';
    /** Closed: the teacher's switch is off. */
    const REASON_SWITCHOFF = 'switchoff';
    /** Closed: switch on, but outside the student's class hours. */
    const REASON_HOURS = 'hours';

    /** @var int */
    protected $now;

    /** @var array|null userid => userid, users blocked by their cohort */
    protected $blocked = null;

    /** @var \stdClass[]|null courseid => course settings row */
    protected $courses = null;

    /** @var array userid => int[] courses where the user has a course VM */
    protected $usercourses = [];

    /** @var bool whether $usercourses holds every user */
    protected $usercoursesloaded = false;

    /** @var array "courseid|userid" => reason */
    protected $coursememo = [];

    /** @var array userid => int[] */
    protected $exammemo = [];

    /**
     * @param int|null $now Instant to evaluate (default: now).
     */
    public function __construct(?int $now = null) {
        $this->now = $now ?? time();
    }

    /**
     * @return int
     */
    public function get_now(): int {
        return $this->now;
    }

    // -- Rules. ---------------------------------------------------------------

    /**
     * Why a VM is closed for its owner, or '' when it is open.
     *
     * @param \stdClass $record VM record (userid, courseid).
     * @return string One of the REASON_* constants, or ''.
     */
    public function reason(\stdClass $record): string {
        $userid = (int) $record->userid;
        $courseid = (int) ($record->courseid ?? 0);

        if ($courseid > 0) {
            $reason = $this->course_reason($courseid, $userid);
            if ($reason !== '') {
                return $reason;
            }
        } else if ($this->is_cohort_blocked($userid)) {
            return self::REASON_COHORT;
        }

        $exam = $this->exam_courseids($userid);
        if ($exam && !in_array($courseid, $exam, true)) {
            return self::REASON_EXAM;
        }
        return '';
    }

    /**
     * @param \stdClass $record
     * @return bool
     */
    public function is_open(\stdClass $record): bool {
        return $this->reason($record) === '';
    }

    /**
     * The course rule alone, for a student of the course.
     *
     * @param int $courseid
     * @param int $userid
     * @return string REASON_DISABLED, REASON_SWITCHOFF, REASON_HOURS or ''.
     */
    public function course_reason(int $courseid, int $userid): string {
        $key = $courseid . '|' . $userid;
        if (array_key_exists($key, $this->coursememo)) {
            return $this->coursememo[$key];
        }

        $settings = $this->get_course($courseid);
        if (!$settings || empty($settings->enabled)) {
            $reason = self::REASON_DISABLED;
        } else if (empty($settings->accessenabled)) {
            $reason = self::REASON_SWITCHOFF;
        } else {
            $reason = '';
            try {
                if (classhours::has_slots($courseid, $this->now)
                        && classhours::current_slot($courseid, $userid, $this->now) === null) {
                    $reason = self::REASON_HOURS;
                }
            } catch (\Throwable $e) {
                // Fail closed: an evaluation VM must not open by accident.
                debugging('local_proxmoxvm: class hours lookup failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
                $reason = self::REASON_HOURS;
            }
        }
        return $this->coursememo[$key] = $reason;
    }

    /**
     * Courses in evaluation mode where the user's course VM is open now.
     *
     * @param int $userid
     * @return int[]
     */
    public function exam_courseids(int $userid): array {
        if (isset($this->exammemo[$userid])) {
            return $this->exammemo[$userid];
        }
        $ids = [];
        foreach ($this->get_user_courseids($userid) as $courseid) {
            $settings = $this->get_course($courseid);
            if ($settings && !empty($settings->exammode) && $this->course_reason($courseid, $userid) === '') {
                $ids[] = $courseid;
            }
        }
        return $this->exammemo[$userid] = $ids;
    }

    // -- Display helpers. -----------------------------------------------------

    /**
     * When an open course VM will close at the latest (end of the current
     * slot, grace included). Null when the switch alone decides.
     *
     * @param \stdClass $record
     * @return int|null
     */
    public function closes_at(\stdClass $record): ?int {
        $courseid = (int) ($record->courseid ?? 0);
        if ($courseid <= 0 || !$this->is_open($record)) {
            return null;
        }
        try {
            $slot = classhours::current_slot($courseid, (int) $record->userid, $this->now);
        } catch (\Throwable $e) {
            return null;
        }
        return $slot === null ? null : $slot[1];
    }

    /**
     * Next opening of a course VM closed only by the class hours.
     *
     * @param \stdClass $record
     * @return int|null
     */
    public function next_opening(\stdClass $record): ?int {
        $courseid = (int) ($record->courseid ?? 0);
        if ($courseid <= 0 || $this->reason($record) !== self::REASON_HOURS) {
            return null;
        }
        try {
            return classhours::next_opening($courseid, (int) $record->userid, $this->now);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Message shown to the owner about the access state of a VM.
     *
     * @param \stdClass $record
     * @return string Empty for an open VM with no closing time.
     */
    public function message(\stdClass $record): string {
        $timeformat = get_string('strftimedaydatetime', 'langconfig');
        switch ($this->reason($record)) {
            case self::REASON_COHORT:
                return get_string('accessblocked_student', 'local_proxmoxvm');
            case self::REASON_EXAM:
                return get_string('accessclosed_exam', 'local_proxmoxvm');
            case self::REASON_DISABLED:
                return get_string('accessclosed_disabled', 'local_proxmoxvm');
            case self::REASON_SWITCHOFF:
                return get_string('accessclosed_switchoff', 'local_proxmoxvm');
            case self::REASON_HOURS:
                $next = $this->next_opening($record);
                return $next
                    ? get_string('accessclosed_hours_next', 'local_proxmoxvm', userdate($next, $timeformat))
                    : get_string('accessclosed_hours', 'local_proxmoxvm');
        }
        $until = $this->closes_at($record);
        return $until ? get_string('accessopen_until', 'local_proxmoxvm',
            userdate($until, get_string('strftimetime', 'langconfig'))) : '';
    }

    // -- Enforcement. ---------------------------------------------------------

    /**
     * Apply the current access state to the ready VMs: a VM that closes (or
     * runs while closed) is powered off, a course VM that opens is started.
     * Only DB work and adhoc tasks: no Proxmox call here.
     *
     * @param \stdClass[]|null $records Ready VM records (default: all of them).
     * @param int|null $now
     * @return array{opened: int, closed: int, poweroff: int, poweron: int}
     */
    public static function apply(?array $records = null, ?int $now = null): array {
        global $DB;

        classhours::reset_cache();
        if ($records === null) {
            $records = $DB->get_records(vm_manager::TABLE, ['provisionstate' => vm_manager::STATE_READY]);
        }
        $access = new self($now);
        $access->preload_user_courses();

        $stats = ['opened' => 0, 'closed' => 0, 'poweroff' => 0, 'poweron' => 0];
        foreach ($records as $record) {
            if ($record->provisionstate !== vm_manager::STATE_READY) {
                continue;
            }
            $open = $access->is_open($record);
            $was = !empty($record->accessopen);

            if ($open !== $was) {
                $DB->set_field(vm_manager::TABLE, 'accessopen', (int) $open, ['id' => $record->id]);
                $record->accessopen = (int) $open;
                $stats[$open ? 'opened' : 'closed']++;
            }

            if (!$open) {
                // Closing now, or restarted outside Moodle while closed. The
                // task checks the real power state before acting. A VM held
                // by a lab inspection is shut down by the inspection itself.
                if (($was || ($record->status ?? '') === 'running') && !vm_manager::is_held($record)) {
                    vm_manager::request_poweroff((int) $record->id);
                    $stats['poweroff']++;
                }
            } else if (!$was && (int) ($record->courseid ?? 0) > 0) {
                // A course VM opens (start of a slot, switch turned on): start
                // it so it is ready when the session begins. Personal VMs that
                // reopen stay stopped: students restart them themselves.
                vm_manager::request_poweron((int) $record->id);
                $stats['poweron']++;
            }
        }
        return $stats;
    }

    // -- Lookups. -------------------------------------------------------------

    /**
     * @param int $userid
     * @return bool
     */
    protected function is_cohort_blocked(int $userid): bool {
        if ($this->blocked === null) {
            $this->blocked = cohort_access::get_blocked_userids();
        }
        return isset($this->blocked[$userid]);
    }

    /**
     * Course settings row, or null if the course never enabled course VMs.
     *
     * @param int $courseid
     * @return \stdClass|null
     */
    protected function get_course(int $courseid): ?\stdClass {
        global $DB;
        if ($this->courses === null) {
            $this->courses = [];
            foreach ($DB->get_records(course_vm::TABLE) as $row) {
                $this->courses[(int) $row->courseid] = $row;
            }
        }
        return $this->courses[$courseid] ?? null;
    }

    /**
     * Courses where the user has a course VM (not being deleted).
     *
     * @param int $userid
     * @return int[]
     */
    protected function get_user_courseids(int $userid): array {
        global $DB;
        if (!$this->usercoursesloaded && !isset($this->usercourses[$userid])) {
            $this->usercourses[$userid] = array_map('intval', $DB->get_fieldset_select(vm_manager::TABLE,
                'courseid', 'userid = :userid AND courseid > 0 AND provisionstate <> :deleting',
                ['userid' => $userid, 'deleting' => vm_manager::STATE_DEPROVISIONING]));
        }
        return $this->usercourses[$userid] ?? [];
    }

    /**
     * Load the course VMs of every user at once (for batch evaluation).
     */
    public function preload_user_courses(): void {
        global $DB;
        $this->usercourses = [];
        $rs = $DB->get_recordset_select(vm_manager::TABLE,
            'courseid > 0 AND provisionstate <> :deleting',
            ['deleting' => vm_manager::STATE_DEPROVISIONING], '', 'id, userid, courseid');
        foreach ($rs as $row) {
            $this->usercourses[(int) $row->userid][] = (int) $row->courseid;
        }
        $rs->close();
        $this->usercoursesloaded = true;
    }
}
