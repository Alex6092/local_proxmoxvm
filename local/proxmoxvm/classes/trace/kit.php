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
 * Traceability kit installed in the course VMs (scripts/tptrace.sh): a
 * timestamped shell history written after each command, and a copy of each
 * command in the system journal (tag "tptrace"). It also makes the journal
 * persistent, so the trace survives the shutdowns between sessions.
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class kit {

    /** Version of scripts/tptrace.sh ("tptrace-version" line): bump it on every change. */
    const VERSION = 1;

    /** Path of the kit in the guest. */
    const GUEST_PATH = '/etc/profile.d/zz-tptrace.sh';

    /**
     * Content of the profile script.
     *
     * @return string
     */
    public static function script(): string {
        global $CFG;
        return (string) file_get_contents($CFG->dirroot . '/local/proxmoxvm/scripts/tptrace.sh');
    }

    /**
     * Shell script that installs the kit (idempotent).
     *
     * @return string
     */
    public static function installer(): string {
        $script = str_replace("\r\n", "\n", self::script());
        $path = self::GUEST_PATH;
        $version = self::VERSION;
        return <<<SH
set -e
mkdir -p /etc/profile.d
cat > {$path}.new <<'TPTRACE_EOF'
{$script}
TPTRACE_EOF
chmod 644 {$path}.new
mv -f {$path}.new {$path}
if [ -f /etc/bash.bashrc ] && ! grep -q 'zz-tptrace.sh' /etc/bash.bashrc; then
    printf '\\n# Lab traceability (Moodle, local_proxmoxvm).\\n[ -r {$path} ] && . {$path}\\n' >> /etc/bash.bashrc
fi
if [ ! -d /var/log/journal ]; then
    mkdir -p /var/log/journal
    systemd-tmpfiles --create --prefix /var/log/journal >/dev/null 2>&1 || true
    journalctl --flush >/dev/null 2>&1 || true
fi
echo "tptrace-installed {$version}"

SH;
    }

    /**
     * Install the kit in a running VM whose guest agent answers.
     *
     * @param client $client
     * @param string $node
     * @param int $vmid
     * @return void
     * @throws \moodle_exception when the installer fails.
     */
    public static function install(client $client, string $node, int $vmid): void {
        $result = $client->agent_run($node, $vmid, '/bin/sh', self::installer(), 60);
        if ($result['exitcode'] !== 0 || strpos($result['out'], 'tptrace-installed') === false) {
            throw new \moodle_exception('erroragent', 'local_proxmoxvm', '',
                'kit: exit ' . $result['exitcode'] . ' ' . trim($result['err']));
        }
    }
}
