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
 * Optional bridge to the class hours plugin (local_classhours), detected at
 * run time: the course timetable (weekly slots per course and group, site
 * holidays, exceptional openings, grace after the end of a slot).
 *
 * Without local_classhours, or for a course without any slot, the course VM
 * access only follows the teacher's switch.
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class classhours {

    /**
     * Whether local_classhours is installed.
     *
     * @return bool
     */
    public static function available(): bool {
        return class_exists('\local_classhours\schedule');
    }

    /**
     * Forget the timetables cached by local_classhours (long-running cron).
     */
    public static function reset_cache(): void {
        if (self::available()) {
            \local_classhours\schedule::reset_cache();
        }
    }

    /**
     * Whether the course has a timetable: a weekly slot, or an exceptional
     * opening that is not over yet.
     *
     * @param int $courseid
     * @param int $now
     * @return bool
     */
    public static function has_slots(int $courseid, int $now): bool {
        if (!self::available()) {
            return false;
        }
        return \local_classhours\schedule::for_course($courseid)->has_slots($now);
    }

    /**
     * The slot of the user (their groups) that contains $now, grace included.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $now
     * @return int[]|null [start, end + grace], or null outside class hours.
     */
    public static function current_slot(int $courseid, int $userid, int $now): ?array {
        if (!self::available()) {
            return null;
        }
        $grace = \local_classhours\schedule::grace();
        $slot = \local_classhours\schedule::for_course($courseid)->interval_for_user($userid, $now, $grace);
        return $slot === null ? null : [(int) $slot[0], (int) $slot[1] + $grace];
    }

    /**
     * Start of the user's next slot after $now.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $now
     * @return int|null Null: no slot in the next 60 days.
     */
    public static function next_opening(int $courseid, int $userid, int $now): ?int {
        if (!self::available()) {
            return null;
        }
        return \local_classhours\schedule::for_course($courseid)->next_opening_for_user($userid, $now);
    }

    /**
     * Course-wide view for the teacher (all groups): the slot that contains
     * $now (grace included), or null.
     *
     * @param int $courseid
     * @param int $now
     * @return int[]|null [start, end + grace]
     */
    public static function current_slot_any(int $courseid, int $now): ?array {
        if (!self::available()) {
            return null;
        }
        $grace = \local_classhours\schedule::grace();
        $slot = \local_classhours\schedule::for_course($courseid)->interval_at(null, $now, $grace);
        return $slot === null ? null : [(int) $slot[0], (int) $slot[1] + $grace];
    }

    /**
     * Course-wide view for the teacher (all groups): next slot start.
     *
     * @param int $courseid
     * @param int $now
     * @return int|null
     */
    public static function next_opening_any(int $courseid, int $now): ?int {
        if (!self::available()) {
            return null;
        }
        return \local_classhours\schedule::for_course($courseid)->next_opening(null, $now);
    }

    /**
     * Link to the class hours page of the course, when the plugin is there.
     *
     * @param int $courseid
     * @return \moodle_url|null
     */
    public static function manage_url(int $courseid): ?\moodle_url {
        global $CFG;
        if (!self::available() || !file_exists($CFG->dirroot . '/local/classhours/manage.php')) {
            return null;
        }
        return new \moodle_url('/local/classhours/manage.php', ['courseid' => $courseid]);
    }
}
