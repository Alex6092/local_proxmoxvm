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

namespace local_proxmoxvm\trace;

use local_proxmoxvm\course_vm;
use local_proxmoxvm\prep\runner;
use local_proxmoxvm\proxmox\client;
use local_proxmoxvm\task\install_trace;
use local_proxmoxvm\vm_access;
use local_proxmoxvm\vm_manager;

defined('MOODLE_INTERNAL') || die();

/**
 * Lab verification of course VMs: public API for other plugins (the AI
 * correction of assignments uses inspect()).
 *
 * An inspection reads what was done in the student's course VM during a time
 * window (commands, sudo, apt, logins, services, modified files) and runs the
 * teacher's checks, through the guest agent. A stopped VM is started for the
 * inspection ("held": the access rules do not stop it, the student stays
 * closed out), then shut down again. Every inspection is logged in
 * local_proxmoxvm_trace.
 *
 * Proxmox calls take time: call inspect() from an adhoc task, never from a
 * web request. It never throws.
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api {

    /** @var string Log of the inspections. */
    const TABLE = 'local_proxmoxvm_trace';

    /** Statuses of an inspection. */
    const STATUS_OK = 'ok';
    /** No wake slot free (or the VM is being inspected): try again later. */
    const STATUS_BUSY = 'busy';
    /** The student has no ready course VM in this course. */
    const STATUS_NOVM = 'novm';
    /** Course VMs or lab verification are not enabled in the course. */
    const STATUS_DISABLED = 'disabled';
    /** The VM is stopped and the caller did not allow waking it. */
    const STATUS_STOPPED = 'stopped';
    /** The guest agent does not answer (stopped by the student, missing...). */
    const STATUS_NOAGENT = 'noagent';
    const STATUS_ERROR = 'error';

    /** Purposes of an inspection. */
    const PURPOSE_CORRECTION = 'correction';
    const PURPOSE_RESET = 'reset';
    const PURPOSE_MANUAL = 'manual';

    /** Seconds an inspection may keep a VM running against the access rules. */
    const HOLD_SECONDS = 900;

    /** Default window of the captures taken without a known start (30 days). */
    const DEFAULT_WINDOW = 30 * DAYSECS;

    /**
     * Whether lab verification is enabled in a course (course VMs on, and the
     * teacher's verification switch on).
     *
     * @param int $courseid
     * @return bool
     */
    public static function is_enabled(int $courseid): bool {
        $settings = course_vm::get_settings($courseid);
        return !empty($settings->enabled) && !empty($settings->verifyenabled);
    }

    /**
     * Inspect the student's course VM.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $from Start of the window (Unix time).
     * @param int $to End of the window (Unix time; 0 = now).
     * @param array $checks Teacher's checks: [['id' => string, 'cmd' => string], ...], run as root.
     *     'script' => true marks a whole analysis script (16000 bytes, 60 s, 32 KB of output).
     * @param bool $wake Start the VM if it is stopped.
     * @param string $initiator Who asks, for the log (e.g. "assignfeedback_ai:42").
     * @param string $purpose One of the PURPOSE_* constants.
     * @return array status, message, vm{name, vmid, hostname, ips, os, users, tptrace},
     *     events[{t, kind: cmd|sudo|apt|login|service|f2b, user, text, source}], untimed[{user, text}],
     *     histories[], files[{path, t, size, owner}], flags[], stats{}, checks{id: {exitcode, stdout,
     *     stderr, ms, timeout, skipped}}, errors[], since, until, collectedat, woke, traceid,
     *     prepared{name, at}: the window starts after this preparation script (null: none ran in it).
     */
    public static function inspect(int $courseid, int $userid, int $from, int $to, array $checks = [],
            bool $wake = true, string $initiator = '', string $purpose = self::PURPOSE_CORRECTION): array {
        try {
            return self::do_inspect($courseid, $userid, $from, $to ?: time(), $checks, $wake, $initiator, $purpose);
        } catch (\Throwable $e) {
            return self::failure(self::STATUS_ERROR, $e->getMessage());
        }
    }

    /**
     * @param int $courseid
     * @param int $userid
     * @param int $from
     * @param int $to
     * @param array $checks
     * @param bool $wake
     * @param string $initiator
     * @param string $purpose
     * @return array
     */
    protected static function do_inspect(int $courseid, int $userid, int $from, int $to, array $checks, bool $wake,
            string $initiator, string $purpose): array {
        if (!self::is_enabled($courseid)) {
            return self::failure(self::STATUS_DISABLED);
        }
        $record = course_vm::get_user_vm($courseid, $userid);
        if (!$record || $record->provisionstate !== vm_manager::STATE_READY
                || empty($record->vmid) || empty($record->node)) {
            return self::failure(self::STATUS_NOVM);
        }

        // One inspection at a time per VM: another one could shut it down.
        $factory = \core\lock\lock_config::get_lock_factory('local_proxmoxvm');
        $vmlock = $factory->get_lock('inspect_' . $record->id, 30, 1800);
        if (!$vmlock) {
            return self::failure(self::STATUS_BUSY, 'inspection in progress');
        }

        // A preparation script ran in the VM during the window: start after
        // it, so that what it did (packages, files, accounts) is not taken for
        // the student's work.
        $prepared = runner::last_preparation((int) $record->id, $from, $to);
        if ($prepared) {
            $from = (int) $prepared->timefinished;
        }

        $client = new client();
        $node = (string) $record->node;
        $vmid = (int) $record->vmid;
        $wakelock = null;
        $woke = false;
        $result = null;

        try {
            vm_manager::set_hold((int) $record->id, time() + self::HOLD_SECONDS);
            $status = $client->vm_current_status($node, $vmid);
            $running = (($status['status'] ?? '') === 'running');

            if (!$running && !$wake) {
                $result = self::failure(self::STATUS_STOPPED);
            } else if (!$running && !($wakelock = self::wake_slot($factory))) {
                $result = self::failure(self::STATUS_BUSY, 'no wake slot');
            } else {
                if (!$running) {
                    $upid = $client->start_vm($node, $vmid);
                    $client->wait_for_task($node, $upid, 120);
                    $woke = true;
                }
                if (!inspector::wait_for_agent($client, $node, $vmid, $woke ? 180 : 60)) {
                    $result = self::failure(self::STATUS_NOAGENT, get_string('trace_noagent', 'local_proxmoxvm'));
                } else {
                    $result = self::from_report(inspector::collect($client, $node, $vmid, $from, $to, $checks));
                    self::update_kit($client, $record);
                }
            }
        } catch (\Throwable $e) {
            $result = self::failure(self::STATUS_ERROR, $e->getMessage());
        } finally {
            if ($woke) {
                self::shutdown_if_closed($client, $record);
            }
            vm_manager::set_hold((int) $record->id, 0);
            if ($wakelock) {
                $wakelock->release();
            }
            $vmlock->release();
        }

        $result['woke'] = $woke;
        $result['vm']['name'] = (string) $record->name;
        $result['vm']['vmid'] = $vmid;
        if ($prepared) {
            $result['prepared'] = ['name' => (string) $prepared->scriptname, 'at' => (int) $prepared->timefinished];
        }
        if ($result['status'] !== self::STATUS_BUSY) {
            $result['traceid'] = self::store($record, $purpose, $initiator, $checks, $from, $to, $result);
        }
        return $result;
    }

    /**
     * Capture the trace of a running course VM just before a reset (called by
     * vm_manager::snapshot_rollback()). Never throws.
     *
     * @param client $client
     * @param \stdClass $record
     */
    public static function capture_before_reset(client $client, \stdClass $record): void {
        global $DB;
        try {
            if (empty($record->courseid) || !self::is_enabled((int) $record->courseid)) {
                return;
            }
            $last = (int) $DB->get_field_sql('SELECT MAX(timecollected) FROM {' . self::TABLE . '} WHERE vmrecordid = ?',
                [$record->id]);
            $from = max($last, time() - self::DEFAULT_WINDOW, (int) $record->timecreated);
            $to = time();
            $node = (string) $record->node;
            $vmid = (int) $record->vmid;
            if (!inspector::wait_for_agent($client, $node, $vmid, 20)) {
                $result = self::failure(self::STATUS_NOAGENT, get_string('trace_noagent', 'local_proxmoxvm'));
            } else {
                $result = self::from_report(inspector::collect($client, $node, $vmid, $from, $to));
            }
            $result['vm']['name'] = (string) $record->name;
            $result['vm']['vmid'] = $vmid;
            self::store($record, self::PURPOSE_RESET, 'reset', [], $from, $to, $result);
        } catch (\Throwable $e) {
            debugging('local_proxmoxvm capture_before_reset: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    // -- Log of the inspections. ------------------------------------------------

    /**
     * Inspections of a student in a course, newest first, without payload.
     *
     * @param int $courseid
     * @param int $userid
     * @return \stdClass[]
     */
    public static function get_traces(int $courseid, int $userid): array {
        global $DB;
        return $DB->get_records(self::TABLE, ['courseid' => $courseid, 'userid' => $userid], 'timecollected DESC',
            'id, vmrecordid, courseid, userid, vmid, purpose, initiator, checkshash, timefrom, timeto, status, woke, '
            . 'sha256, errormessage, timecollected');
    }

    /**
     * Number of inspections per student of a course.
     *
     * @param int $courseid
     * @return array userid => count
     */
    public static function count_traces(int $courseid): array {
        global $DB;
        return $DB->get_records_sql_menu('SELECT userid, COUNT(1) FROM {' . self::TABLE . '} WHERE courseid = ? '
            . 'GROUP BY userid', [$courseid]);
    }

    /**
     * One inspection with its decoded result.
     *
     * @param int $traceid
     * @return array|null ['row' => \stdClass, 'result' => array]
     */
    public static function get_trace(int $traceid): ?array {
        global $DB;
        $row = $DB->get_record(self::TABLE, ['id' => $traceid]);
        if (!$row) {
            return null;
        }
        return ['row' => $row, 'result' => self::decode((string) $row->payload)];
    }

    /**
     * Delete the inspections older than the retention period.
     *
     * @return int Number of rows deleted.
     */
    public static function purge(): int {
        global $DB;
        $days = (int) get_config('local_proxmoxvm', 'traceretentiondays');
        if ($days <= 0) {
            return 0;
        }
        $before = time() - $days * DAYSECS;
        $count = $DB->count_records_select(self::TABLE, 'timecollected < ?', [$before]);
        if ($count) {
            $DB->delete_records_select(self::TABLE, 'timecollected < ?', [$before]);
        }
        return $count;
    }

    // -- Traceability kit. --------------------------------------------------------

    /**
     * Whether the VM lacks the current traceability kit.
     *
     * @param \stdClass $record
     * @return bool
     */
    public static function kit_outdated(\stdClass $record): bool {
        return (int) ($record->traceversion ?? 0) < kit::VERSION;
    }

    /**
     * Queue the installation of the kit in a course VM.
     *
     * @param int $recordid
     */
    public static function request_kit_install(int $recordid): void {
        $task = new install_trace();
        $task->set_custom_data(['recordid' => $recordid]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Install the kit in a VM if it is running (its next start does it
     * otherwise).
     *
     * @param int $recordid
     * @return bool Whether the kit is installed now.
     * @throws \moodle_exception when the VM runs but its agent does not answer (task retried).
     */
    public static function install_kit(int $recordid): bool {
        global $DB;
        $record = $DB->get_record(vm_manager::TABLE, ['id' => $recordid]);
        if (!$record || $record->provisionstate !== vm_manager::STATE_READY || empty($record->vmid)
                || empty($record->courseid) || !self::is_enabled((int) $record->courseid)) {
            return false;
        }
        if (!self::kit_outdated($record)) {
            return true;
        }
        $client = new client();
        $status = $client->vm_current_status($record->node, (int) $record->vmid);
        if (($status['status'] ?? '') !== 'running') {
            return false;
        }
        if (!inspector::wait_for_agent($client, $record->node, (int) $record->vmid, 150)) {
            throw new \moodle_exception('erroragent', 'local_proxmoxvm', '', get_string('trace_noagent', 'local_proxmoxvm'));
        }
        kit::install($client, $record->node, (int) $record->vmid);
        $DB->set_field(vm_manager::TABLE, 'traceversion', kit::VERSION, ['id' => $record->id]);
        return true;
    }

    // -- Helpers. -----------------------------------------------------------------

    /**
     * Take a free wake slot (at most "maxwake" VMs started at once for
     * inspections and preparations).
     *
     * @param \core\lock\lock_factory $factory
     * @param int $lifetime Longest time the slot may be held (seconds).
     * @return \core\lock\lock|null
     */
    public static function wake_slot($factory, int $lifetime = 1800) {
        $max = (int) get_config('local_proxmoxvm', 'maxwake');
        if ($max <= 0) {
            $max = 4;
        }
        for ($i = 1; $i <= $max; $i++) {
            $lock = $factory->get_lock('wake_' . $i, 0, $lifetime);
            if ($lock) {
                return $lock;
            }
        }
        return null;
    }

    /**
     * Shut a VM started for an inspection (or a preparation) down again,
     * unless its access opened in the meantime (the student's slot began).
     *
     * @param client $client
     * @param \stdClass $record
     */
    public static function shutdown_if_closed(client $client, \stdClass $record): void {
        global $DB;
        $fresh = $DB->get_record(vm_manager::TABLE, ['id' => $record->id]);
        if (!$fresh) {
            return;
        }
        $fresh->holduntil = 0;
        if ((new vm_access())->is_open($fresh)) {
            $DB->set_field(vm_manager::TABLE, 'status', 'running', ['id' => $record->id]);
            return;
        }
        try {
            $upid = $client->shutdown_vm($fresh->node, (int) $fresh->vmid, ['timeout' => 60, 'forceStop' => 1]);
            $client->wait_for_task($fresh->node, $upid, 120);
        } catch (\Throwable $e) {
            try {
                $upid = $client->stop_vm($fresh->node, (int) $fresh->vmid);
                $client->wait_for_task($fresh->node, $upid, 60);
            } catch (\Throwable $ignore) {
                // The reconcile task stops it at the latest 5 minutes later.
                $ignore = null;
            }
        }
        $DB->update_record(vm_manager::TABLE, (object) ['id' => $fresh->id, 'status' => 'stopped',
            'statuschecked' => time(), 'timemodified' => time()]);
    }

    /**
     * Install or update the kit while the VM is up (best effort).
     *
     * @param client $client
     * @param \stdClass $record
     */
    public static function update_kit(client $client, \stdClass $record): void {
        global $DB;
        if (!self::kit_outdated($record)) {
            return;
        }
        try {
            kit::install($client, $record->node, (int) $record->vmid);
            $DB->set_field(vm_manager::TABLE, 'traceversion', kit::VERSION, ['id' => $record->id]);
        } catch (\Throwable $e) {
            debugging('local_proxmoxvm kit: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Result of a successful inspection, from the report of inspect.py.
     *
     * @param array $report
     * @return array
     */
    protected static function from_report(array $report): array {
        $ident = (array) ($report['identity'] ?? []);
        $result = self::failure(self::STATUS_OK);
        $result['vm'] = [
            'name' => '',
            'vmid' => 0,
            'hostname' => (string) ($ident['hostname'] ?? ''),
            'ips' => array_values(array_map('strval', (array) ($ident['ips'] ?? []))),
            'os' => (string) ($ident['os'] ?? ''),
            'users' => array_values(array_map('strval', (array) ($ident['users'] ?? []))),
            'tptrace' => (int) ($ident['tptrace'] ?? 0),
        ];
        foreach (['events', 'untimed', 'histories', 'files', 'flags', 'errors'] as $key) {
            $result[$key] = array_values((array) ($report[$key] ?? []));
        }
        $result['stats'] = (array) ($report['stats'] ?? []);
        $result['checks'] = (array) ($report['checks'] ?? []);
        $result['since'] = (int) ($report['since'] ?? 0);
        $result['until'] = (int) ($report['until'] ?? 0);
        return $result;
    }

    /**
     * Empty result with a status.
     *
     * @param string $status
     * @param string $message
     * @return array
     */
    protected static function failure(string $status, string $message = ''): array {
        return [
            'status' => $status,
            'message' => $message,
            'vm' => ['name' => '', 'vmid' => 0, 'hostname' => '', 'ips' => [], 'os' => '', 'users' => [], 'tptrace' => 0],
            'events' => [],
            'untimed' => [],
            'histories' => [],
            'files' => [],
            'flags' => [],
            'stats' => [],
            'checks' => [],
            'errors' => [],
            'since' => 0,
            'until' => 0,
            'collectedat' => time(),
            'woke' => false,
            'traceid' => 0,
            'prepared' => null,
        ];
    }

    /**
     * Log an inspection.
     *
     * @param \stdClass $record VM record.
     * @param string $purpose
     * @param string $initiator
     * @param array $checks
     * @param int $from
     * @param int $to
     * @param array $result
     * @return int Row id.
     */
    protected static function store(\stdClass $record, string $purpose, string $initiator, array $checks, int $from,
            int $to, array $result): int {
        global $DB;
        $json = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $clean = inspector::clean_checks($checks);
        return (int) $DB->insert_record(self::TABLE, (object) [
            'vmrecordid' => (int) $record->id,
            'courseid' => (int) $record->courseid,
            'userid' => (int) $record->userid,
            'vmid' => (int) $record->vmid,
            'purpose' => $purpose,
            'initiator' => \core_text::substr($initiator, 0, 100),
            'checkshash' => $clean ? sha1(json_encode($clean)) : '',
            'timefrom' => $from,
            'timeto' => $to,
            'status' => $result['status'],
            'woke' => empty($result['woke']) ? 0 : 1,
            'payload' => base64_encode(gzcompress((string) $json, 6)),
            'sha256' => hash('sha256', (string) $json),
            'errormessage' => $result['message'] !== '' ? \core_text::substr($result['message'], 0, 1000) : null,
            'timecollected' => time(),
        ]);
    }

    /**
     * Decode a stored payload.
     *
     * @param string $payload
     * @return array
     */
    protected static function decode(string $payload): array {
        $raw = base64_decode($payload, true);
        $json = $raw !== false ? @gzuncompress($raw) : false;
        $data = $json !== false ? json_decode($json, true) : null;
        return is_array($data) ? $data : self::failure(self::STATUS_ERROR, 'unreadable payload');
    }
}
