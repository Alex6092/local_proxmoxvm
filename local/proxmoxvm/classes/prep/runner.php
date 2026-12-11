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

namespace local_proxmoxvm\prep;

use local_proxmoxvm\course_vm;
use local_proxmoxvm\proxmox\client;
use local_proxmoxvm\task\prepare_vm;
use local_proxmoxvm\trace\api as trace_api;
use local_proxmoxvm\trace\inspector;
use local_proxmoxvm\vm_manager;

defined('MOODLE_INTERNAL') || die();

/**
 * VM preparation: scripts saved by the teachers of a course and run as root in
 * its course VMs through the QEMU guest agent (install packages, create the
 * accounts and files of the next lab...).
 *
 * A launch queues one run per VM (adhoc task prepare_vm). A running VM is
 * prepared at once; a stopped one is started for it, without being opened to
 * the student ("held", as for the lab inspections, at most "maxwake" at
 * once), then shut down again. When the script succeeds, a snapshot named
 * after it may be taken, to which the teacher can bring a VM back later.
 *
 * The script is written to a root-only temporary file and run there, with
 * its arguments, standard input on /dev/null and a time limit. Every run is
 * logged (who, when, SHA-256 of the script, exit code, end of the output).
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class runner {

    /** @var string Scripts of the courses. */
    const SCRIPTS = 'local_proxmoxvm_prepscript';
    /** @var string Runs (one per VM and per launch). */
    const RUNS = 'local_proxmoxvm_preprun';

    /** Statuses of a run. */
    const STATUS_QUEUED = 'queued';
    const STATUS_RUNNING = 'running';
    const STATUS_OK = 'ok';
    /** The script ended with a non-zero exit code. */
    const STATUS_FAILED = 'failed';
    /** The script was stopped at its time limit. */
    const STATUS_TIMEOUT = 'timeout';
    /** Proxmox, guest agent or wrapper error: the script may not have run. */
    const STATUS_ERROR = 'error';
    /** The VM does not exist anymore or is not ready. */
    const STATUS_NOVM = 'novm';

    /** Largest script (bytes): base64-encoded, it must fit in the 64 KiB the Proxmox API accepts. */
    const MAX_SCRIPT_BYTES = 40000;
    /** Longest argument line. */
    const MAX_ARGS_LENGTH = 1000;
    /** End of the output kept (bytes). */
    const MAX_OUTPUT_BYTES = 32000;
    /** Largest input sent to the guest agent. */
    const MAX_INPUT = 62000;
    /** Default time limit of a script (seconds). */
    const DEFAULT_TIMEOUT = 900;
    /** Shortest time limit (seconds). */
    const MIN_TIMEOUT = 60;
    /** A run still waiting (wake slot, busy VM) after this is given up. */
    const GIVE_UP_AFTER = 6 * HOURSECS;
    /** Delay before a waiting run is tried again (seconds). */
    const RETRY_DELAY = 60;
    /** Snapshot names Proxmox or this plugin keep for themselves. */
    const RESERVED_SNAPSHOTS = ['initial', 'current', 'vzdump'];

    /** Last line written by the wrapper. */
    const END_MARKER = '@@MOODLE_PREP_END@@';
    /** Written by the wrapper when it could not even start the script. */
    const FAIL_MARKER = '@@MOODLE_PREP_FAIL@@';

    // -- Scripts. -------------------------------------------------------------

    /**
     * Scripts of a course, by name.
     *
     * @param int $courseid
     * @return \stdClass[]
     */
    public static function get_scripts(int $courseid): array {
        global $DB;
        return $DB->get_records(self::SCRIPTS, ['courseid' => $courseid], 'name ASC');
    }

    /**
     * One script of a course.
     *
     * @param int $courseid
     * @param int $scriptid
     * @return \stdClass|false
     */
    public static function get_script(int $courseid, int $scriptid) {
        global $DB;
        return $DB->get_record(self::SCRIPTS, ['id' => $scriptid, 'courseid' => $courseid]);
    }

    /**
     * Save (create or update) a script of a course.
     *
     * @param int $courseid
     * @param int $scriptid 0 to create.
     * @param string $name
     * @param string $content
     * @param string $args
     * @param int $timeout Seconds.
     * @param bool $snapshot
     * @param int $userid Teacher saving it.
     * @return int Script id.
     */
    public static function save_script(int $courseid, int $scriptid, string $name, string $content, string $args,
            int $timeout, bool $snapshot, int $userid): int {
        global $DB;
        $content = self::normalize_content($content);
        $row = (object) [
            'courseid' => $courseid,
            'name' => \core_text::substr(trim($name), 0, 40),
            'content' => $content,
            'args' => trim(str_replace(["\r\n", "\r", "\n"], ' ', $args)),
            'timeout' => self::clamp_timeout($timeout),
            'snapshot' => $snapshot ? 1 : 0,
            'sha256' => hash('sha256', $content),
            'usermodified' => $userid,
            'timemodified' => time(),
        ];
        if ($scriptid && self::get_script($courseid, $scriptid)) {
            $row->id = $scriptid;
            $DB->update_record(self::SCRIPTS, $row);
            return $scriptid;
        }
        $row->timecreated = $row->timemodified;
        return (int) $DB->insert_record(self::SCRIPTS, $row);
    }

    /**
     * Delete a script (its runs stay in the log).
     *
     * @param int $courseid
     * @param int $scriptid
     */
    public static function delete_script(int $courseid, int $scriptid): void {
        global $DB;
        $DB->delete_records(self::SCRIPTS, ['id' => $scriptid, 'courseid' => $courseid]);
    }

    /**
     * UTF-8, Unix line endings, no byte order mark, final newline: a script
     * written on Windows would otherwise fail in bash ("\r: command not
     * found"), and the database refuses invalid UTF-8.
     *
     * @param string $content
     * @return string
     */
    public static function normalize_content(string $content): string {
        if (strncmp($content, "\xEF\xBB\xBF", 3) === 0) {
            $content = substr($content, 3);
        }
        if (function_exists('mb_check_encoding') && !mb_check_encoding($content, 'UTF-8')) {
            // A file saved by a Windows editor in its legacy encoding.
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        if ($content !== '' && substr($content, -1) !== "\n") {
            $content .= "\n";
        }
        return $content;
    }

    /**
     * Why a script cannot be saved, or null.
     *
     * @param string $content Normalised content.
     * @return string|null String identifier of the error.
     */
    public static function validate_content(string $content): ?string {
        if (trim($content) === '') {
            return 'prep_error_empty';
        }
        if (strlen($content) > self::MAX_SCRIPT_BYTES) {
            return 'prep_error_toolarge';
        }
        if (strpos($content, "\0") !== false) {
            return 'prep_error_binary';
        }
        return null;
    }

    /**
     * Name of the snapshot taken after a script: what Proxmox accepts
     * (a letter, then letters, digits, "-" and "_", 40 at most).
     *
     * @param string $name Script name.
     * @return string Empty when nothing usable is left.
     */
    public static function snapshot_name(string $name): string {
        if (class_exists('\core_text')) {
            $name = \core_text::specialtoascii($name);
        }
        $snap = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '_', trim($name)), '_-');
        if ($snap === '') {
            return '';
        }
        if (!preg_match('/^[A-Za-z]/', $snap)) {
            $snap = 'p_' . $snap;
        }
        $snap = substr($snap, 0, 40);
        if (strlen($snap) < 2) {
            $snap .= '_prep';
        }
        return $snap;
    }

    /**
     * Whether a snapshot name is kept by Proxmox or by this plugin.
     *
     * @param string $snap
     * @return bool
     */
    public static function is_reserved_snapshot(string $snap): bool {
        return in_array(strtolower($snap), self::RESERVED_SNAPSHOTS, true);
    }

    /**
     * Longest time limit a teacher may give a script (seconds).
     *
     * @return int
     */
    public static function max_timeout(): int {
        $minutes = (int) get_config('local_proxmoxvm', 'prepmaxtimeout');
        return max(self::MIN_TIMEOUT, ($minutes > 0 ? $minutes : 60) * MINSECS);
    }

    /**
     * @param int $timeout Seconds.
     * @return int Seconds, within the allowed range.
     */
    public static function clamp_timeout(int $timeout): int {
        if ($timeout <= 0) {
            $timeout = self::DEFAULT_TIMEOUT;
        }
        return min(self::max_timeout(), max(self::MIN_TIMEOUT, $timeout));
    }

    // -- Wrapper sent to the guest. -------------------------------------------

    /**
     * Split an argument line as a shell would, without any expansion: words
     * separated by spaces, '...' and "..." group words, a backslash escapes
     * the next character. "$" and "!" stay as they are (passwords).
     *
     * @param string $line
     * @return string[]
     */
    public static function split_args(string $line): array {
        $line = trim(str_replace(["\r\n", "\r", "\n", "\t"], ' ', $line));
        $args = [];
        $current = '';
        $inword = false;
        $quote = '';
        $length = strlen($line);
        for ($i = 0; $i < $length; $i++) {
            $c = $line[$i];
            if ($quote === "'") {
                if ($c === "'") {
                    $quote = '';
                } else {
                    $current .= $c;
                }
            } else if ($quote === '"') {
                if ($c === '"') {
                    $quote = '';
                } else if ($c === '\\' && $i + 1 < $length && ($line[$i + 1] === '"' || $line[$i + 1] === '\\')) {
                    $current .= $line[++$i];
                } else {
                    $current .= $c;
                }
            } else if ($c === "'" || $c === '"') {
                $quote = $c;
                $inword = true;
            } else if ($c === '\\' && $i + 1 < $length) {
                $current .= $line[++$i];
                $inword = true;
            } else if ($c === ' ') {
                if ($inword) {
                    $args[] = $current;
                    $current = '';
                    $inword = false;
                }
            } else {
                $current .= $c;
                $inword = true;
            }
        }
        if ($inword) {
            $args[] = $current;
        }
        return $args;
    }

    /**
     * Quote a word for the shell (single quotes: nothing is expanded).
     *
     * @param string $word
     * @return string
     */
    public static function quote_arg(string $word): string {
        return "'" . str_replace("'", "'\\''", $word) . "'";
    }

    /**
     * Shell script sent to /bin/sh through the guest agent. It writes the
     * teacher's script (base64, so any encoding survives the API) to a
     * root-only temporary directory, runs it with its arguments, standard
     * input on /dev/null (a "read" gets end of file instead of eating the
     * rest of this wrapper) and a time limit, then prints the end of the
     * output and a last line: END_MARKER rc=<exit code> secs=<duration>
     * bytes=<output size>. A script starting with "#!" runs with its own
     * interpreter, any other with bash.
     *
     * @param string $content Normalised script.
     * @param string[] $args
     * @param int $timeout Seconds.
     * @return string
     */
    public static function build_wrapper(string $content, array $args, int $timeout): string {
        $b64 = chunk_split(base64_encode($content), 76, "\n");
        $quoted = implode(' ', array_map([self::class, 'quote_arg'], $args));
        $end = self::END_MARKER;
        $fail = self::FAIL_MARKER;
        $max = self::MAX_OUTPUT_BYTES;
        return <<<SH
export PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
export HOME=/root LANG=C.UTF-8 LC_ALL=C.UTF-8 TERM=dumb DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=a MOODLE_PREP=1
umask 022
d=\$(mktemp -d /root/.moodle-prep.XXXXXX 2>/dev/null || mktemp -d) || { echo "{$fail} mktemp"; exit 0; }
chmod 700 "\$d"
base64 -d > "\$d/prep" <<'MOODLE_PREP_B64'
{$b64}MOODLE_PREP_B64
if [ \$? -ne 0 ]; then echo "{$fail} base64"; rm -rf "\$d"; exit 0; fi
chmod 700 "\$d/prep"
cd /root 2>/dev/null || cd /
s=\$(date +%s)
case "\$(head -c 2 "\$d/prep")" in
  '#!') timeout -k 10 {$timeout} "\$d/prep" {$quoted} </dev/null >"\$d/out" 2>&1 ;;
  *) timeout -k 10 {$timeout} /bin/bash "\$d/prep" {$quoted} </dev/null >"\$d/out" 2>&1 ;;
esac
rc=\$?
e=\$(date +%s)
bytes=\$(wc -c < "\$d/out" 2>/dev/null | tr -d ' ')
tail -c {$max} "\$d/out" 2>/dev/null
echo
echo "{$end} rc=\$rc secs=\$((e - s)) bytes=\${bytes:-0}"
cd /
rm -rf "\$d"

SH;
    }

    /**
     * Read what the wrapper printed.
     *
     * @param string $out Standard output of the wrapper.
     * @param string $err Its standard error.
     * @param int $timeout Time limit given to the script (seconds).
     * @return array{status: string, exitcode: ?int, secs: int, output: string, message: string}
     */
    public static function parse_output(string $out, string $err, int $timeout): array {
        $out = str_replace("\r\n", "\n", $out);
        $result = ['status' => self::STATUS_ERROR, 'exitcode' => null, 'secs' => 0, 'output' => '', 'message' => ''];
        $pattern = '/(?:^|\n)' . preg_quote(self::END_MARKER, '/') . ' rc=(\d+) secs=(-?\d+) bytes=(\d+)\s*\z/';
        if (!preg_match($pattern, $out, $m, PREG_OFFSET_CAPTURE)) {
            $why = preg_match('/' . preg_quote(self::FAIL_MARKER, '/') . ' (\S+)/', $out, $f) ? $f[1] : 'no end marker';
            $result['message'] = trim('wrapper: ' . $why . ' ' . trim($err));
            $result['output'] = rtrim($out);
            return $result;
        }
        $exitcode = (int) $m[1][0];
        $secs = max(0, (int) $m[2][0]);
        $bytes = (int) $m[3][0];
        $output = rtrim(substr($out, 0, $m[0][1]));
        if ($bytes > self::MAX_OUTPUT_BYTES) {
            $output = "[...]\n" . $output;
        }
        $result['exitcode'] = $exitcode;
        $result['secs'] = $secs;
        $result['output'] = $output;
        if ($exitcode === 124 || ($exitcode === 137 && $secs >= $timeout)) {
            $result['status'] = self::STATUS_TIMEOUT;
        } else {
            $result['status'] = $exitcode === 0 ? self::STATUS_OK : self::STATUS_FAILED;
        }
        return $result;
    }

    // -- Launches. ------------------------------------------------------------

    /**
     * Queue a script in course VMs (one run per VM). VMs that are not ready,
     * belong to another course or are already being prepared are skipped.
     *
     * @param \stdClass $script
     * @param \stdClass[] $records VM records.
     * @param int $userid Teacher who launches it.
     * @return array{queued: int, skipped: int}
     */
    public static function launch(\stdClass $script, array $records, int $userid): array {
        global $DB;
        $active = self::active_runs((int) $script->courseid);
        $stats = ['queued' => 0, 'skipped' => 0];
        foreach ($records as $record) {
            if ((int) $record->courseid !== (int) $script->courseid
                    || $record->provisionstate !== vm_manager::STATE_READY || empty($record->vmid)
                    || isset($active[(int) $record->id])) {
                $stats['skipped']++;
                continue;
            }
            $runid = $DB->insert_record(self::RUNS, (object) [
                'scriptid' => (int) $script->id,
                'scriptname' => (string) $script->name,
                'sha256' => (string) $script->sha256,
                'courseid' => (int) $script->courseid,
                'vmrecordid' => (int) $record->id,
                'userid' => (int) $record->userid,
                'vmid' => (int) $record->vmid,
                'launchedby' => $userid,
                'status' => self::STATUS_QUEUED,
                'timecreated' => time(),
            ]);
            $task = new prepare_vm();
            $task->set_custom_data(['runid' => (int) $runid]);
            \core\task\manager::queue_adhoc_task($task);
            $stats['queued']++;
        }
        return $stats;
    }

    /**
     * Runs of a course still waiting or running (stale ones excluded), by VM.
     *
     * @param int $courseid
     * @return \stdClass[] vmrecordid => run
     */
    public static function active_runs(int $courseid): array {
        global $DB;
        $active = [];
        $runs = $DB->get_records_select(self::RUNS, 'courseid = ? AND status IN (?, ?)',
            [$courseid, self::STATUS_QUEUED, self::STATUS_RUNNING], 'id ASC');
        foreach ($runs as $run) {
            if (!self::is_stale($run)) {
                $active[(int) $run->vmrecordid] = $run;
            }
        }
        return $active;
    }

    /**
     * Whether a waiting or running run was abandoned (cron process killed...).
     *
     * @param \stdClass $run
     * @return bool
     */
    public static function is_stale(\stdClass $run): bool {
        if ($run->status === self::STATUS_RUNNING) {
            return (int) $run->timestarted < time() - self::max_timeout() - HOURSECS;
        }
        if ($run->status === self::STATUS_QUEUED) {
            return (int) $run->timecreated < time() - self::GIVE_UP_AFTER - HOURSECS;
        }
        return false;
    }

    /**
     * Last run of each VM of a course (of one script, or of any).
     *
     * @param int $courseid
     * @param int $scriptid 0 = any script.
     * @return \stdClass[] vmrecordid => run
     */
    public static function latest_runs(int $courseid, int $scriptid = 0): array {
        global $DB;
        $params = ['courseid' => $courseid];
        $where = 'courseid = :courseid';
        if ($scriptid) {
            $where .= ' AND scriptid = :scriptid';
            $params['scriptid'] = $scriptid;
        }
        $latest = [];
        foreach ($DB->get_records_select(self::RUNS, $where, $params, 'id DESC') as $run) {
            if (!isset($latest[(int) $run->vmrecordid])) {
                $latest[(int) $run->vmrecordid] = $run;
            }
        }
        return $latest;
    }

    /**
     * Summary of the last launch of each script of a course.
     *
     * @param int $courseid
     * @return array scriptid => ['time' => int, 'total' => int, 'ok' => int, 'pending' => int, 'failed' => int]
     */
    public static function launch_summaries(int $courseid): array {
        global $DB;
        $summaries = [];
        $byscript = [];
        foreach ($DB->get_records(self::RUNS, ['courseid' => $courseid], 'id DESC') as $run) {
            $key = (int) $run->scriptid . ':' . (int) $run->vmrecordid;
            if (isset($byscript[$key])) {
                continue;
            }
            $byscript[$key] = true;
            $sid = (int) $run->scriptid;
            if (!isset($summaries[$sid])) {
                $summaries[$sid] = ['time' => 0, 'total' => 0, 'ok' => 0, 'pending' => 0, 'failed' => 0];
            }
            $summaries[$sid]['time'] = max($summaries[$sid]['time'], (int) $run->timecreated);
            $summaries[$sid]['total']++;
            if ($run->status === self::STATUS_OK) {
                $summaries[$sid]['ok']++;
            } else if (in_array($run->status, [self::STATUS_QUEUED, self::STATUS_RUNNING], true) && !self::is_stale($run)) {
                $summaries[$sid]['pending']++;
            } else {
                $summaries[$sid]['failed']++;
            }
        }
        return $summaries;
    }

    /**
     * Snapshots taken after successful preparations, per VM of a course.
     *
     * @param int $courseid
     * @return array vmrecordid => [snapshot name => time taken], newest first
     */
    public static function snapshots(int $courseid): array {
        global $DB;
        $snaps = [];
        $runs = $DB->get_records_select(self::RUNS, "courseid = ? AND status = ? AND snapshotname <> ''",
            [$courseid, self::STATUS_OK], 'timefinished DESC', 'id, vmrecordid, vmid, snapshotname, timefinished');
        foreach ($runs as $run) {
            $id = (int) $run->vmrecordid;
            if (!isset($snaps[$id][$run->snapshotname])) {
                $snaps[$id][$run->snapshotname] = (int) $run->timefinished;
            }
        }
        return $snaps;
    }

    /**
     * Last preparation that ended in a time window: an inspection for the
     * correction starts after it, so that what the script did (packages,
     * files, accounts) is not taken for the student's work.
     *
     * @param int $vmrecordid
     * @param int $from
     * @param int $to
     * @return \stdClass|null id, scriptname, timefinished
     */
    public static function last_preparation(int $vmrecordid, int $from, int $to): ?\stdClass {
        global $DB;
        $runs = $DB->get_records_select(self::RUNS,
            'vmrecordid = ? AND timestarted > 0 AND timefinished > ? AND timefinished <= ?',
            [$vmrecordid, $from, $to], 'timefinished DESC', 'id, scriptname, timefinished', 0, 1);
        return $runs ? reset($runs) : null;
    }

    // -- Execution (adhoc task). ----------------------------------------------

    /**
     * Run a queued run. Never throws.
     *
     * @param int $runid
     * @return int Seconds after which the task must try again (0: done).
     */
    public static function execute_run(int $runid): int {
        global $DB;
        try {
            $run = $DB->get_record(self::RUNS, ['id' => $runid]);
            if (!$run) {
                return 0;
            }
            if ($run->status === self::STATUS_RUNNING) {
                // A previous attempt died in the middle: the state of the VM is unknown.
                self::finish($run, ['status' => self::STATUS_ERROR,
                    'message' => get_string('prep_interrupted', 'local_proxmoxvm')]);
                return 0;
            }
            if ($run->status !== self::STATUS_QUEUED) {
                return 0;
            }
            return self::do_execute($run);
        } catch (\Throwable $e) {
            try {
                $DB->update_record(self::RUNS, (object) ['id' => $runid, 'status' => self::STATUS_ERROR,
                    'message' => \core_text::substr($e->getMessage(), 0, 1000), 'timefinished' => time()]);
            } catch (\Throwable $ignore) {
                $ignore = null;
            }
            return 0;
        }
    }

    /**
     * @param \stdClass $run Queued run.
     * @return int Retry delay (0: done).
     */
    protected static function do_execute(\stdClass $run): int {
        global $DB;

        $script = $DB->get_record(self::SCRIPTS, ['id' => $run->scriptid, 'courseid' => $run->courseid]);
        if (!$script) {
            self::finish($run, ['status' => self::STATUS_ERROR,
                'message' => get_string('prep_scriptdeleted', 'local_proxmoxvm')]);
            return 0;
        }
        if ($script->sha256 !== $run->sha256) {
            self::finish($run, ['status' => self::STATUS_ERROR,
                'message' => get_string('prep_scriptchanged', 'local_proxmoxvm')]);
            return 0;
        }
        $record = $DB->get_record(vm_manager::TABLE, ['id' => $run->vmrecordid, 'courseid' => $run->courseid]);
        if (!$record || $record->provisionstate !== vm_manager::STATE_READY || empty($record->vmid)
                || empty($record->node) || !course_vm::is_enabled((int) $run->courseid)) {
            self::finish($run, ['status' => self::STATUS_NOVM]);
            return 0;
        }
        if ((int) $run->timecreated < time() - self::GIVE_UP_AFTER) {
            self::finish($run, ['status' => self::STATUS_ERROR,
                'message' => get_string('prep_gaveup', 'local_proxmoxvm')]);
            return 0;
        }

        $timeout = self::clamp_timeout((int) $script->timeout);
        $lifetime = $timeout + 2 * HOURSECS;

        // One job at a time per VM: an inspection could shut it down, or read
        // the preparation as the student's work.
        $factory = \core\lock\lock_config::get_lock_factory('local_proxmoxvm');
        $vmlock = $factory->get_lock('inspect_' . $record->id, 5, $lifetime);
        if (!$vmlock) {
            $DB->set_field(self::RUNS, 'message', get_string('prep_waitvm', 'local_proxmoxvm'), ['id' => $run->id]);
            return self::RETRY_DELAY;
        }

        $client = new client();
        $node = (string) $record->node;
        $vmid = (int) $record->vmid;
        $wakelock = null;
        $woke = false;
        $started = false;
        $fields = [];
        $retry = 0;

        try {
            vm_manager::set_hold((int) $record->id, time() + $lifetime);
            $status = $client->vm_current_status($node, $vmid);
            $running = (($status['status'] ?? '') === 'running');

            if (!$running && !($wakelock = trace_api::wake_slot($factory, $lifetime))) {
                $retry = self::RETRY_DELAY;
                $DB->set_field(self::RUNS, 'message', get_string('prep_waitslot', 'local_proxmoxvm'), ['id' => $run->id]);
            } else {
                $started = true;
                $DB->update_record(self::RUNS, (object) ['id' => $run->id, 'status' => self::STATUS_RUNNING,
                    'vmid' => $vmid, 'message' => null, 'timestarted' => time()]);
                if (!$running) {
                    $upid = $client->start_vm($node, $vmid);
                    $client->wait_for_task($node, $upid, 120);
                    $woke = true;
                }
                if (!inspector::wait_for_agent($client, $node, $vmid, $woke ? 180 : 60)) {
                    $fields = ['status' => self::STATUS_ERROR,
                        'message' => get_string('trace_noagent', 'local_proxmoxvm')];
                } else {
                    if (trace_api::is_enabled((int) $record->courseid)) {
                        // Kit first: the snapshot below then contains it.
                        trace_api::update_kit($client, $record);
                    }
                    $fields = self::run_script($client, $node, $vmid, $script, $timeout);
                    if ($fields['status'] === self::STATUS_OK && !empty($script->snapshot)) {
                        $fields = array_merge($fields, self::take_snapshot($client, $node, $vmid, (string) $script->name));
                    }
                }
            }
        } catch (\Throwable $e) {
            $fields = ['status' => self::STATUS_ERROR, 'message' => $e->getMessage()];
        } finally {
            if ($woke) {
                trace_api::shutdown_if_closed($client, $record);
            }
            vm_manager::set_hold((int) $record->id, 0);
            if ($wakelock) {
                $wakelock->release();
            }
            $vmlock->release();
        }

        if ($retry) {
            return $retry;
        }
        if (!$started && !$fields) {
            $fields = ['status' => self::STATUS_ERROR];
        }
        $fields['woke'] = $woke ? 1 : 0;
        self::finish($run, $fields);
        return 0;
    }

    /**
     * Send the wrapper and read its result.
     *
     * @param client $client
     * @param string $node
     * @param int $vmid
     * @param \stdClass $script
     * @param int $timeout
     * @return array Fields of the run.
     */
    protected static function run_script(client $client, string $node, int $vmid, \stdClass $script, int $timeout): array {
        $wrapper = self::build_wrapper((string) $script->content, self::split_args((string) $script->args), $timeout);
        if (strlen($wrapper) > self::MAX_INPUT) {
            return ['status' => self::STATUS_ERROR, 'message' => get_string('prep_error_toolarge', 'local_proxmoxvm',
                self::MAX_SCRIPT_BYTES)];
        }
        $result = $client->agent_run($node, $vmid, '/bin/sh', $wrapper, $timeout + 90, 3);
        $parsed = self::parse_output((string) $result['out'], (string) $result['err'], $timeout);
        $fields = [
            'status' => $parsed['status'],
            'exitcode' => $parsed['exitcode'],
            'output' => $parsed['output'],
        ];
        if ($parsed['message'] !== '') {
            $fields['message'] = $parsed['message'];
        } else if ($parsed['status'] === self::STATUS_TIMEOUT) {
            $fields['message'] = get_string('prep_timedout', 'local_proxmoxvm', (int) round($timeout / 60));
        }
        return $fields;
    }

    /**
     * Snapshot named after the script (replaces an older one of the same
     * name). A failure leaves the run successful, with a message.
     *
     * @param client $client
     * @param string $node
     * @param int $vmid
     * @param string $scriptname
     * @return array Fields of the run.
     */
    protected static function take_snapshot(client $client, string $node, int $vmid, string $scriptname): array {
        $snap = self::snapshot_name($scriptname);
        if ($snap === '' || self::is_reserved_snapshot($snap)) {
            return ['message' => get_string('prep_error_snapname', 'local_proxmoxvm')];
        }
        try {
            foreach ($client->list_snapshots($node, $vmid) as $existing) {
                if (($existing['name'] ?? '') === $snap) {
                    $upid = $client->delete_snapshot($node, $vmid, $snap);
                    $client->wait_for_task($node, $upid, 300);
                    break;
                }
            }
            $upid = $client->create_snapshot($node, $vmid, $snap,
                'Moodle: VM preparation "' . $snap . '", ' . date('Y-m-d H:i'));
            $client->wait_for_task($node, $upid, 600);
            return ['snapshotname' => $snap];
        } catch (\Throwable $e) {
            return ['message' => get_string('prep_snapshotfailed', 'local_proxmoxvm', $e->getMessage())];
        }
    }

    /**
     * Record the end of a run.
     *
     * @param \stdClass $run
     * @param array $fields status, exitcode, output, message, woke, snapshotname.
     */
    protected static function finish(\stdClass $run, array $fields): void {
        global $DB;
        $row = (object) ['id' => $run->id, 'timefinished' => time()];
        foreach (['status', 'exitcode', 'woke', 'snapshotname'] as $name) {
            if (array_key_exists($name, $fields)) {
                $row->$name = $fields[$name];
            }
        }
        if (array_key_exists('output', $fields)) {
            $row->output = function_exists('fix_utf8') ? fix_utf8((string) $fields['output']) : (string) $fields['output'];
        }
        $row->message = isset($fields['message']) && $fields['message'] !== ''
            ? \core_text::substr((string) $fields['message'], 0, 1000) : null;
        $DB->update_record(self::RUNS, $row);
    }

    // -- Maintenance. ---------------------------------------------------------

    /**
     * Delete the runs older than the retention period of the inspections.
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
        $select = 'timecreated < ? AND status NOT IN (?, ?)';
        $params = [$before, self::STATUS_QUEUED, self::STATUS_RUNNING];
        $count = $DB->count_records_select(self::RUNS, $select, $params);
        if ($count) {
            $DB->delete_records_select(self::RUNS, $select, $params);
        }
        return $count;
    }

    /**
     * The course was deleted: its scripts and runs go with it.
     *
     * @param int $courseid
     */
    public static function course_deleted(int $courseid): void {
        global $DB;
        $DB->delete_records(self::SCRIPTS, ['courseid' => $courseid]);
        $DB->delete_records(self::RUNS, ['courseid' => $courseid]);
    }
}
