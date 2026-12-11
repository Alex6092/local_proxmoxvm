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

use local_proxmoxvm\proxmox\client;

defined('MOODLE_INTERNAL') || die();

/**
 * Runs scripts/inspect.py in a running VM through the guest agent and
 * returns its decoded report. No power management and no storage here: see
 * api for those.
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class inspector {

    /** Interpreter in the guest (cloud-init images depend on Python 3). */
    const PYTHON = '/usr/bin/python3';

    /** Proxmox caps input-data at 64 KiB: keep a margin. */
    const MAX_INPUT = 60000;

    /** Maximum number of checks, and length of one command. */
    const MAX_CHECKS = 30;
    const MAX_CHECK_LENGTH = 1000;

    /** Length of a whole analysis script (check flagged "script"). */
    const MAX_SCRIPT_LENGTH = 16000;

    /** Seconds allowed to inspect.py (trace, analysis script, then checks: about 3 min at most). */
    const TIMEOUT = 240;

    /**
     * Wait until the guest agent answers.
     *
     * @param client $client
     * @param string $node
     * @param int $vmid
     * @param int $timeout Seconds.
     * @return bool
     */
    public static function wait_for_agent(client $client, string $node, int $vmid, int $timeout = 120): bool {
        $start = time();
        while (true) {
            try {
                $client->agent_ping($node, $vmid);
                return true;
            } catch (\Throwable $e) {
                if ((time() - $start) >= $timeout) {
                    return false;
                }
            }
            sleep(3);
        }
    }

    /**
     * Keep the checks that can be sent: id and command, size limits. A check
     * flagged "script" is a whole analysis script: longer, with its own time
     * and output limits in inspect.py.
     *
     * @param array $checks [['id' => string, 'cmd' => string, 'script' => bool], ...]
     * @return array
     */
    public static function clean_checks(array $checks): array {
        $clean = [];
        foreach ($checks as $check) {
            $check = (array) $check;
            $id = substr(trim((string) ($check['id'] ?? '')), 0, 64);
            $script = !empty($check['script']);
            $cmd = str_replace("\r\n", "\n", trim((string) ($check['cmd'] ?? '')));
            $max = $script ? self::MAX_SCRIPT_LENGTH : self::MAX_CHECK_LENGTH;
            if ($id === '' || $cmd === '' || strlen($cmd) > $max) {
                continue;
            }
            $clean[] = $script ? ['id' => $id, 'cmd' => $cmd, 'script' => true] : ['id' => $id, 'cmd' => $cmd];
            if (count($clean) >= self::MAX_CHECKS) {
                break;
            }
        }
        return $clean;
    }

    /**
     * Script sent to the guest: the parameters line, then scripts/inspect.py.
     *
     * @param int $since
     * @param int $until
     * @param array $checks Cleaned checks.
     * @return string
     */
    public static function build_script(int $since, int $until, array $checks): string {
        global $CFG;
        $body = (string) file_get_contents($CFG->dirroot . '/local/proxmoxvm/scripts/inspect.py');
        $body = str_replace("\r\n", "\n", $body);
        // Drop the checks that do not fit in input-data, last ones first.
        while (true) {
            $params = base64_encode(json_encode(['since' => $since, 'until' => $until, 'checks' => $checks],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
            $script = "PARAMS_B64 = '{$params}'\n" . $body;
            if (strlen($script) <= self::MAX_INPUT || !$checks) {
                return $script;
            }
            array_pop($checks);
        }
    }

    /**
     * Run the inspection in a running VM whose agent answers.
     *
     * @param client $client
     * @param string $node
     * @param int $vmid
     * @param int $since
     * @param int $until
     * @param array $checks
     * @return array Decoded report of inspect.py.
     * @throws \moodle_exception when the script cannot run or its output is not JSON.
     */
    public static function collect(client $client, string $node, int $vmid, int $since, int $until,
            array $checks = []): array {
        $checks = self::clean_checks($checks);
        $script = self::build_script($since, $until, $checks);
        $result = $client->agent_run($node, $vmid, self::PYTHON, $script, self::TIMEOUT);

        $report = json_decode(trim($result['out']), true);
        if (!is_array($report) || !isset($report['format'])) {
            $detail = 'exit ' . $result['exitcode'] . ': ' . trim(shorten_text($result['err'] ?: $result['out'], 300));
            throw new \moodle_exception('errorinspect', 'local_proxmoxvm', '', $detail);
        }
        // Checks that were dropped for size are reported as skipped. Each
        // result keeps its command, for the inspection log.
        if (!isset($report['checks']) || !is_array($report['checks'])) {
            $report['checks'] = [];
        }
        foreach ($checks as $check) {
            $id = $check['id'];
            if (!isset($report['checks'][$id]) || !is_array($report['checks'][$id])) {
                $report['checks'][$id] = ['skipped' => true];
            }
            $report['checks'][$id]['cmd'] = $check['cmd'];
        }
        if (!empty($result['truncated'])) {
            $report['flags'][] = 'output_truncated';
        }
        return $report;
    }
}
