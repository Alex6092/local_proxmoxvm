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
 * Per-cohort VM access switch.
 *
 * A teacher can block a provisioning cohort: its members can no longer see,
 * control or open the console of their VMs from Moodle, and their VMs are
 * stopped (and kept stopped by the access tasks). A user is blocked as soon
 * as ONE of their provisioning cohorts is blocked; all of their personal VMs
 * (automatic and extra ones) are concerned, but NOT their course VMs, which
 * follow their course's own switch (see vm_access).
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cohort_access {

    /** @var string DB table. */
    const TABLE = 'local_proxmoxvm_cohort';

    /**
     * IDs of the cohorts configured to trigger provisioning.
     *
     * @return int[]
     */
    public static function get_enabled_cohorts(): array {
        $raw = (string) get_config('local_proxmoxvm', 'cohorts');
        if ($raw === '') {
            return [];
        }
        return array_values(array_unique(array_filter(array_map('intval', explode(',', $raw)))));
    }

    /**
     * @param int $cohortid
     * @return bool
     */
    public static function is_cohort_enabled(int $cohortid): bool {
        return in_array($cohortid, self::get_enabled_cohorts(), true);
    }

    /**
     * @param int $cohortid
     * @return bool
     */
    public static function is_cohort_blocked(int $cohortid): bool {
        global $DB;
        return $DB->record_exists(self::TABLE, ['cohortid' => $cohortid, 'blocked' => 1]);
    }

    /**
     * Whether the user belongs to at least one blocked provisioning cohort.
     *
     * @param int $userid
     * @return bool
     */
    public static function is_user_blocked(int $userid): bool {
        global $DB;
        $enabled = self::get_enabled_cohorts();
        if (empty($enabled)) {
            return false;
        }
        list($insql, $params) = $DB->get_in_or_equal($enabled, SQL_PARAMS_NAMED);
        $params['userid'] = $userid;
        $sql = "SELECT 1
                  FROM {cohort_members} cm
                  JOIN {" . self::TABLE . "} pc ON pc.cohortid = cm.cohortid
                 WHERE cm.userid = :userid
                   AND pc.blocked = 1
                   AND cm.cohortid $insql";
        return $DB->record_exists_sql($sql, $params);
    }

    /**
     * All blocked user ids, in one query (for list pages and the reconcile task).
     *
     * @return array userid => userid
     */
    public static function get_blocked_userids(): array {
        global $DB;
        $enabled = self::get_enabled_cohorts();
        if (empty($enabled)) {
            return [];
        }
        list($insql, $params) = $DB->get_in_or_equal($enabled, SQL_PARAMS_NAMED);
        $sql = "SELECT DISTINCT cm.userid
                  FROM {cohort_members} cm
                  JOIN {" . self::TABLE . "} pc ON pc.cohortid = cm.cohortid
                 WHERE pc.blocked = 1
                   AND cm.cohortid $insql";
        $ids = $DB->get_fieldset_sql($sql, $params);
        $ids = array_map('intval', $ids);
        return $ids ? array_combine($ids, $ids) : [];
    }

    /**
     * Turn the switch of a cohort on or off. Blocking queues a power-off task
     * for every ready personal VM of the cohort's members; unblocking leaves
     * the VMs stopped (students restart them from their dashboard).
     *
     * @param int $cohortid
     * @param bool $blocked
     * @return int Number of power-off tasks queued.
     */
    public static function set_blocked(int $cohortid, bool $blocked): int {
        global $DB;

        $now = time();
        $existing = $DB->get_record(self::TABLE, ['cohortid' => $cohortid]);
        if ($existing) {
            if ((int) $existing->blocked !== (int) $blocked) {
                $existing->blocked = (int) $blocked;
                $existing->timemodified = $now;
                $DB->update_record(self::TABLE, $existing);
            }
        } else {
            $DB->insert_record(self::TABLE, (object) [
                'cohortid'     => $cohortid,
                'blocked'      => (int) $blocked,
                'timemodified' => $now,
            ]);
        }

        // Every personal VM that closes gets a power-off task (the task checks
        // the real power state before acting). Course VMs are not concerned.
        return vm_access::apply()['poweroff'];
    }

    /**
     * Overview of the provisioning cohorts for the teacher page: name, member
     * and VM counts (from cached status, no Proxmox call) and switch state.
     *
     * @return \stdClass[] Keyed by cohort id, ordered by name.
     */
    public static function get_overview(): array {
        global $DB;
        $enabled = self::get_enabled_cohorts();
        if (empty($enabled)) {
            return [];
        }
        list($insql, $params) = $DB->get_in_or_equal($enabled, SQL_PARAMS_NAMED);
        $params['running'] = 'running';
        $vmtable = vm_manager::TABLE;
        $sql = "SELECT c.id, c.name, c.idnumber,
                       COALESCE(pc.blocked, 0) AS blocked,
                       COALESCE(pc.timemodified, 0) AS timemodified,
                       (SELECT COUNT(1)
                          FROM {cohort_members} cm1
                         WHERE cm1.cohortid = c.id) AS members,
                       (SELECT COUNT(1)
                          FROM {{$vmtable}} v2
                          JOIN {cohort_members} cm2 ON cm2.userid = v2.userid
                         WHERE cm2.cohortid = c.id
                           AND v2.courseid = 0) AS vms,
                       (SELECT COUNT(1)
                          FROM {{$vmtable}} v3
                          JOIN {cohort_members} cm3 ON cm3.userid = v3.userid
                         WHERE cm3.cohortid = c.id
                           AND v3.courseid = 0
                           AND v3.status = :running) AS running
                  FROM {cohort} c
             LEFT JOIN {" . self::TABLE . "} pc ON pc.cohortid = c.id
                 WHERE c.id $insql
              ORDER BY c.name ASC";
        return $DB->get_records_sql($sql, $params);
    }
}
