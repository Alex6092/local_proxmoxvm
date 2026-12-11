# -*- coding: utf-8 -*-
# This file is part of the local_proxmoxvm plugin for Moodle - GPL v3 or later.
"""Lab inspection of a course VM (local_proxmoxvm).

Moodle sends this script on the standard input of /usr/bin/python3 through
the QEMU guest agent: it runs as root, without a terminal. Moodle prepends one
line, PARAMS_B64 = '<base64 JSON>', holding the parameters:
    since, until   window to report on (Unix timestamps)
    checks         [{"id": ..., "cmd": ..., "script": bool}] commands written by
                   a teacher; "script" marks a whole analysis script (60 s and
                   32 KB of output instead of 15 s and 4 KB)

Part 1 only reads: who the VM is, and what happened between since and until
(commands, sudo, apt, logins, services, fail2ban, modified files).
Part 2 runs the teacher's checks, each with bash in a clean environment.
The verdict of each check is computed by Moodle, not here.

Prints a single JSON document (ASCII) on standard output.
Python 3.5+ and its standard library only (cloud-init images ship it).
"""

import base64
import glob
import gzip
import json
import os
import re
import socket
import stat
import subprocess
import sys
import time

try:
    import pwd
except ImportError:  # Not Linux: only for the local tests of the parsers.
    pwd = None

try:
    PARAMS_B64  # noqa: F821 - prepended by Moodle.
except NameError:
    PARAMS_B64 = ''

FORMAT = 1
TPTRACE_FILE = '/etc/profile.d/zz-tptrace.sh'
SAFE_PATH = '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin'
CLEAN_ENV = {'PATH': SAFE_PATH, 'LANG': 'C.UTF-8', 'LC_ALL': 'C.UTF-8', 'HOME': '/root', 'TERM': 'dumb'}

# Caps, so that the output stays small (a few hundred KB at most).
MAX_TEXT = 1000
MAX_UNTIMED = 400
MAX_FILES = 500
KIND_CAPS = {'cmd': 2000, 'sudo': 500, 'apt': 100, 'login': 200, 'service': 300, 'f2b': 200}
HISTORY_READ_MAX = 4 * 1024 * 1024

FILE_ROOTS = ['/etc', '/root', '/home', '/opt', '/srv', '/var/www', '/usr/local']
FILE_SKIP_DIRS = {'.cache', '.git', 'node_modules', '__pycache__', '.npm', '.cargo', '.rustup', '.vscode-server'}
FILE_SKIP = re.compile(r'^/etc/(ld\.so\.cache|resolv\.conf|mtab|adjtime|machine-id|\.pwd\.lock)$')
FILE_BUDGET = 15.0
FILE_MAX_VISITS = 200000

CHECK_TIMEOUT = 15
CHECK_BUDGET = 90.0
CHECK_OUTPUT = 4096
SCRIPT_TIMEOUT = 60
SCRIPT_OUTPUT = 32768

SERVICE_NOISE = re.compile(
    r'session-\d+\.scope|user@\d+\.service|user-runtime-dir@|apt-daily|man-db|logrotate|motd-news|e2scrub|'
    r'fstrim|phpsessionclean|sysstat|systemd-tmpfiles|dpkg-db-backup|update-notifier|ua-timer|fwupd|'
    r'packagekit|snapd|anacron|systemd-hostnamed|systemd-timedated|systemd-localed|plymouth|getty|'
    r'systemd-journal-flush|cloud-|qemu-guest-agent|systemd-update-utmp|\.timer|\.slice|\.mount|\.socket|'
    r'\.target|\.device|\.path', re.I)

HISTORY_OFF = re.compile(
    r'^\s*(unset\s+HISTFILE|(export\s+)?HISTFILE=/dev/null|(export\s+)?HISTSIZE=0\b|'
    r'(export\s+)?HISTFILESIZE=0\b|set\s+\+o\s+history)', re.M)


# -- Helpers. -----------------------------------------------------------------

def clip(text, limit=MAX_TEXT):
    """Text without NUL bytes, cut to limit characters."""
    if not isinstance(text, str):
        text = str(text)
    text = text.replace('\x00', '')
    return text if len(text) <= limit else text[:limit] + '...'


def run(argv, timeout=20):
    """Run a command in a clean environment: (returncode, stdout, stderr).

    returncode is -1 when the command cannot start and -2 on timeout.
    Never raises.
    """
    try:
        proc = subprocess.Popen(argv, stdin=subprocess.DEVNULL, stdout=subprocess.PIPE,
                                stderr=subprocess.PIPE, env=CLEAN_ENV)
    except Exception as exc:  # pylint: disable=broad-except
        return -1, '', str(exc)
    try:
        out, err = proc.communicate(timeout=timeout)
    except subprocess.TimeoutExpired:
        proc.kill()
        out, err = proc.communicate()
        return -2, out.decode('utf-8', 'replace'), 'timeout'
    return proc.returncode, out.decode('utf-8', 'replace'), err.decode('utf-8', 'replace')


def read_text(path, maxbytes=HISTORY_READ_MAX):
    """End of a text file (maxbytes at most), gzip files included."""
    opener = gzip.open if path.endswith('.gz') else open
    with opener(path, 'rb') as handle:
        if not path.endswith('.gz'):
            size = os.fstat(handle.fileno()).st_size
            if size > maxbytes:
                handle.seek(size - maxbytes)
        data = handle.read(maxbytes)
    return data.decode('utf-8', 'replace')


def owner_name(uid):
    if pwd is None:
        return str(uid)
    try:
        return pwd.getpwuid(uid).pw_name
    except KeyError:
        return str(uid)


def local_ts(text, fmt):
    """Unix time of a local date string (the VM's own time zone)."""
    return int(time.mktime(time.strptime(text, fmt)))


# -- Parsers (pure functions, tested locally). ----------------------------------

TPTRACE_RE = re.compile(r'^u=(\S*) tty=(.*?) pwd=(.*?) cmd=(.*)$', re.S)
ZSH_RE = re.compile(r'^: (\d{9,11}):\d+;(.*)$')
STAMP_RE = re.compile(r'^#(\d{9,11})$')
SUDO_RE = re.compile(r'^\s*(\S+) : .*?COMMAND=(.*)$')
SSH_OK_RE = re.compile(r'^Accepted (\S+) for (\S+) from (\S+)')
SSH_FAIL_RE = re.compile(r'^(Failed \S+ for (?:invalid user )?(\S+) from (\S+)|Invalid user (\S*) from (\S+))')
LOGIN_RE = re.compile(r'session opened for user (\S+?)(?:\(|\s|$)')
F2B_RE = re.compile(r'^(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d),\d+\s+\S+\s+\[\d+\]:\s+\w+\s+(.*)$')


def parse_tptrace(message):
    """Fields of a tptrace journal message, or None."""
    match = TPTRACE_RE.match(message)
    if not match:
        return None
    return {'user': match.group(1), 'tty': match.group(2), 'pwd': match.group(3), 'cmd': match.group(4)}


def parse_history(text):
    """[(timestamp or None, command)] of a bash (HISTTIMEFORMAT) or zsh history."""
    items = []
    stamp = None
    for line in text.splitlines():
        match = STAMP_RE.match(line)
        if match:
            stamp = int(match.group(1))
            continue
        match = ZSH_RE.match(line)
        if match:
            items.append((int(match.group(1)), match.group(2)))
            stamp = None
            continue
        if line.strip() == '':
            continue
        items.append((stamp, line))
        stamp = None
    return items


def parse_sudo(message):
    """(user, command) of a sudo journal message, or None. Refusals are marked."""
    match = SUDO_RE.match(message)
    if not match:
        return None
    command = match.group(2).strip()
    if 'incorrect password' in message or 'NOT in sudoers' in message or 'command not allowed' in message:
        command = '[refused] ' + command
    return match.group(1), command


def parse_apt_history(text):
    """[(timestamp, user, commandline, detail)] of an apt history.log."""
    entries = []
    for block in re.split(r'\n\s*\n', text):
        fields = {}
        for line in block.splitlines():
            if ': ' in line:
                key, value = line.split(': ', 1)
                fields[key.strip()] = value.strip()
        start = fields.get('Start-Date')
        if not start:
            continue
        try:
            stamp = local_ts(re.sub(r'\s+', ' ', start), '%Y-%m-%d %H:%M:%S')
        except ValueError:
            continue
        user = re.sub(r'\s*\(\d+\)$', '', fields.get('Requested-By', ''))
        detail = []
        for key in ('Install', 'Remove', 'Purge', 'Upgrade'):
            if key in fields:
                detail.append(key + ': ' + fields[key])
        entries.append((stamp, user, fields.get('Commandline', ''), clip(' | '.join(detail), 400)))
    return entries


def parse_fail2ban(text):
    """[(timestamp, message)] of the relevant fail2ban.log lines (bans, jails)."""
    entries = []
    for line in text.splitlines():
        match = F2B_RE.match(line)
        if not match:
            continue
        message = match.group(2)
        if not re.search(r"\b(Ban|Unban|Restore Ban)\b|Jail '[^']+' (started|stopped)", message):
            continue
        try:
            entries.append((local_ts(match.group(1), '%Y-%m-%d %H:%M:%S'), message.strip()))
        except ValueError:
            continue
    return entries


# -- Collectors. ----------------------------------------------------------------

class Inspection(object):
    """Collects everything into self.result."""

    def __init__(self, since, until):
        self.since = since
        self.until = until
        self.flags = set()
        self.events = {kind: [] for kind in KIND_CAPS}
        self.stats = {}
        self.result = {
            'format': FORMAT, 'now': int(time.time()), 'since': since, 'until': until,
            'identity': {}, 'events': [], 'untimed': [], 'histories': [], 'files': [],
            'flags': [], 'stats': {}, 'checks': {}, 'errors': [],
        }

    def guard(self, name, func, *args):
        try:
            return func(*args)
        except Exception as exc:  # pylint: disable=broad-except
            self.result['errors'].append(clip('%s: %s' % (name, exc), 300))
            return None

    def add(self, stamp, kind, user, text, source, **extra):
        if stamp is None or stamp < self.since or stamp > self.until:
            return
        event = {'t': int(stamp), 'kind': kind, 'user': user or '', 'text': clip(text), 'source': source}
        for key, value in extra.items():
            event[key] = clip(value, 300)
        self.events[kind].append(event)

    def journal(self, args):
        """[(timestamp, entry)] of journalctl -o json for the window, or None without journalctl."""
        code, out, err = run(['journalctl', '--no-pager', '-o', 'json', '--since', '@%d' % self.since,
                              '--until', '@%d' % self.until] + args, timeout=40)
        if code == -1:
            self.flags.add('no_journalctl')
            return None
        entries = []
        for line in out.splitlines():
            try:
                entry = json.loads(line)
                stamp = int(entry.get('__REALTIME_TIMESTAMP', '0')) // 1000000
            except ValueError:
                continue
            entries.append((stamp, entry))
        return entries

    @staticmethod
    def message(entry):
        msg = entry.get('MESSAGE', '')
        if isinstance(msg, list):  # Non UTF-8 message: a list of bytes.
            try:
                msg = bytes(msg).decode('utf-8', 'replace')
            except (TypeError, ValueError):
                msg = ''
        return msg or ''

    # Identity of the VM.
    def identity(self):
        ident = {'hostname': socket.gethostname(), 'ips': [], 'os': '', 'users': [], 'tptrace': 0}
        code, out, err = run(['ip', '-o', '-4', 'addr', 'show'], 10)
        ident['ips'] = [ip for ip in re.findall(r'inet (\d+\.\d+\.\d+\.\d+)/', out) if not ip.startswith('127.')]
        try:
            with open('/etc/os-release') as handle:
                match = re.search(r'^PRETTY_NAME="?([^"\n]*)', handle.read(), re.M)
                ident['os'] = match.group(1) if match else ''
        except OSError:
            pass
        if pwd is not None:
            ident['users'] = sorted(p.pw_name for p in pwd.getpwall()
                                    if p.pw_uid == 0 or (1000 <= p.pw_uid < 60000
                                                         and not p.pw_shell.endswith(('nologin', 'false'))))
        try:
            with open(TPTRACE_FILE) as handle:
                match = re.search(r'tptrace-version:\s*(\d+)', handle.read())
                ident['tptrace'] = int(match.group(1)) if match else 0
        except OSError:
            self.flags.add('tptrace_missing')
        if not os.path.isdir('/var/log/journal'):
            self.flags.add('journal_volatile')
        ident['python'] = sys.version.split()[0]
        self.result['identity'] = ident

    # Commands logged by the tptrace kit.
    def tptrace(self):
        entries = self.journal(['-t', 'tptrace'])
        seen = {}
        for stamp, entry in entries or []:
            fields = parse_tptrace(self.message(entry))
            if not fields:
                continue
            self.add(stamp, 'cmd', fields['user'], fields['cmd'], 'tptrace', tty=fields['tty'], pwd=fields['pwd'])
            seen.setdefault((fields['user'], fields['cmd'].strip()), []).append(stamp)
        return seen

    # Shell histories of root and of the human users.
    def histories(self, tptrace_seen):
        homes = []
        if pwd is not None:
            for entry in pwd.getpwall():
                if entry.pw_uid == 0 or 1000 <= entry.pw_uid < 60000:
                    homes.append((entry.pw_name, entry.pw_dir))
        done = set()
        for user, home in homes:
            for name in ('.bash_history', '.zsh_history'):
                path = os.path.join(home or '/', name)
                if path in done:
                    continue
                done.add(path)
                self.history_file(user, path, name == '.bash_history', tptrace_seen)

    def history_file(self, user, path, always, tptrace_seen):
        meta = {'user': user, 'path': path, 'exists': False, 'size': 0, 'mtime': 0, 'lines': 0,
                'timed': 0, 'inwindow': 0, 'untimed': 0, 'devnull': False, 'symlink': False}
        try:
            info = os.lstat(path)
        except OSError:
            if always:
                self.result['histories'].append(meta)
            return
        meta['exists'] = True
        meta['symlink'] = stat.S_ISLNK(info.st_mode)
        if meta['symlink'] and os.path.realpath(path) == '/dev/null':
            meta['devnull'] = True
            self.flags.add('history_devnull:' + user)
            self.result['histories'].append(meta)
            return
        try:
            info = os.stat(path)
            meta['size'] = info.st_size
            meta['mtime'] = int(info.st_mtime)
            items = parse_history(read_text(path))
        except OSError as exc:
            self.result['errors'].append(clip('%s: %s' % (path, exc), 300))
            self.result['histories'].append(meta)
            return
        meta['lines'] = len(items)
        untimed = []
        for stamp, command in items:
            if stamp is None:
                untimed.append(command)
                continue
            meta['timed'] += 1
            if stamp < self.since or stamp > self.until:
                continue
            meta['inwindow'] += 1
            # Already logged by tptrace (same user and command, a few seconds apart).
            near = tptrace_seen.get((user, command.strip()), [])
            if any(abs(stamp - other) <= 5 for other in near):
                continue
            self.add(stamp, 'cmd', user, command, 'history')
        meta['untimed'] = len(untimed)
        for command in untimed[-MAX_UNTIMED:]:
            self.result['untimed'].append({'user': user, 'text': clip(command)})
        self.result['histories'].append(meta)

    # Settings that switch the shell history off.
    def history_settings(self):
        files = ['/etc/bash.bashrc', '/etc/profile', '/etc/environment'] + glob.glob('/etc/profile.d/*.sh')
        files += glob.glob('/root/.bashrc') + glob.glob('/root/.profile') + glob.glob('/root/.bash_profile')
        files += glob.glob('/home/*/.bashrc') + glob.glob('/home/*/.profile') + glob.glob('/home/*/.bash_profile')
        for path in files:
            if path == TPTRACE_FILE:
                continue
            try:
                with open(path, 'rb') as handle:
                    text = handle.read(512 * 1024).decode('utf-8', 'replace')
            except OSError:
                continue
            if HISTORY_OFF.search(text):
                self.flags.add('history_disabled:' + path)

    # sudo and su.
    def sudo(self):
        for stamp, entry in self.journal(['_COMM=sudo']) or []:
            parsed = parse_sudo(self.message(entry))
            if parsed:
                self.add(stamp, 'sudo', parsed[0], parsed[1], 'journal')
        for stamp, entry in self.journal(['_COMM=su']) or []:
            msg = self.message(entry)
            match = re.match(r'^\(to (\S+)\) (\S+) on (\S+)', msg)
            if match:
                self.add(stamp, 'login', match.group(2), 'su -> ' + match.group(1) + ' (' + match.group(3) + ')',
                         'journal')

    # apt.
    def apt(self):
        for path in sorted(glob.glob('/var/log/apt/history.log*')):
            try:
                if os.stat(path).st_mtime < self.since:
                    continue
                text = read_text(path)
            except (OSError, EOFError) as exc:
                self.result['errors'].append(clip('%s: %s' % (path, exc), 300))
                continue
            for stamp, user, command, detail in parse_apt_history(text):
                self.add(stamp, 'apt', user, command or detail, 'apt', detail=detail)

    # SSH, console and other logins.
    def logins(self):
        failed = 0
        for stamp, entry in self.journal(['-u', 'ssh.service', '-u', 'sshd.service']) or []:
            msg = self.message(entry)
            match = SSH_OK_RE.match(msg)
            if match:
                self.add(stamp, 'login', match.group(2), 'ssh ' + msg, 'journal')
                continue
            match = SSH_FAIL_RE.match(msg)
            if match:
                failed += 1
                if failed <= 50:
                    self.add(stamp, 'login', match.group(2) or match.group(4) or '', 'ssh ' + msg, 'journal')
        self.stats['ssh_failed'] = failed
        for stamp, entry in self.journal(['_COMM=login']) or []:
            match = LOGIN_RE.search(self.message(entry))
            if match:
                self.add(stamp, 'login', match.group(1), 'console ' + self.message(entry), 'journal')

    # Services started, stopped or reloaded by systemd.
    def services(self):
        for stamp, entry in self.journal(['_PID=1']) or []:
            msg = self.message(entry)
            if not msg.startswith(('Started ', 'Stopped ', 'Reloaded ', 'Failed to start ', 'Failed with ')) \
                    and 'Failed with result' not in msg:
                continue
            unit = entry.get('UNIT') or entry.get('USER_UNIT') or ''
            if not isinstance(unit, str):
                unit = ''
            if SERVICE_NOISE.search(unit + ' ' + msg):
                continue
            self.add(stamp, 'service', '', (unit + ': ' if unit and unit not in msg else '') + msg, 'journal')

    # fail2ban.
    def fail2ban(self):
        for path in sorted(glob.glob('/var/log/fail2ban.log*')):
            try:
                if os.stat(path).st_mtime < self.since:
                    continue
                text = read_text(path)
            except (OSError, EOFError) as exc:
                self.result['errors'].append(clip('%s: %s' % (path, exc), 300))
                continue
            for stamp, message in parse_fail2ban(text):
                self.add(stamp, 'f2b', '', message, 'fail2ban')

    # Files modified in the window.
    def files(self):
        found = []
        visits = 0
        start = time.time()
        truncated = False
        for root in FILE_ROOTS:
            if truncated or not os.path.isdir(root):
                continue
            for dirpath, dirnames, filenames in os.walk(root, followlinks=False):
                dirnames[:] = [d for d in dirnames if d not in FILE_SKIP_DIRS]
                for name in filenames:
                    visits += 1
                    if visits > FILE_MAX_VISITS or time.time() - start > FILE_BUDGET:
                        truncated = True
                        break
                    path = os.path.join(dirpath, name)
                    try:
                        info = os.lstat(path)
                    except OSError:
                        continue
                    if not (stat.S_ISREG(info.st_mode) or stat.S_ISLNK(info.st_mode)):
                        continue
                    mtime = int(info.st_mtime)
                    if self.since <= mtime <= self.until and not FILE_SKIP.search(path):
                        found.append({'path': clip(path, 300), 't': mtime, 'size': info.st_size,
                                      'owner': owner_name(info.st_uid)})
                if truncated:
                    break
        found.sort(key=lambda item: item['t'])
        if len(found) > MAX_FILES:
            found = found[-MAX_FILES:]
            truncated = True
        self.result['files'] = found
        if truncated:
            self.flags.add('files_truncated')

    # The teacher's checks. A check flagged "script" (a whole analysis script)
    # gets its own time and output limits, outside the budget of the others.
    def checks(self, checks):
        results = {}
        spent = 0.0
        for check in checks:
            cid = clip(check.get('id', ''), 64)
            command = check.get('cmd', '')
            if not cid or not command:
                continue
            script = bool(check.get('script'))
            if not script and spent > CHECK_BUDGET:
                results[cid] = {'skipped': True}
                continue
            began = time.time()
            code, out, err = run(['/bin/bash', '--noprofile', '--norc', '-c', command],
                                 SCRIPT_TIMEOUT if script else CHECK_TIMEOUT)
            elapsed = time.time() - began
            if not script:
                spent += elapsed
            limit = SCRIPT_OUTPUT if script else CHECK_OUTPUT
            results[cid] = {
                'exitcode': code, 'stdout': clip(out, limit), 'stderr': clip(err, limit // 4),
                'ms': int(elapsed * 1000), 'timeout': code == -2, 'skipped': False,
            }
        self.result['checks'] = results

    def finish(self):
        merged = []
        for kind, events in self.events.items():
            events.sort(key=lambda item: item['t'])
            cap = KIND_CAPS[kind]
            if len(events) > cap:
                self.stats['dropped_' + kind] = len(events) - cap
                events = events[-cap:]
            merged.extend(events)
        merged.sort(key=lambda item: (item['t'], item['kind']))
        self.result['events'] = merged
        self.result['flags'] = sorted(self.flags)
        self.result['stats'] = self.stats
        return self.result


def main():
    params = {}
    if PARAMS_B64:
        params = json.loads(base64.b64decode(PARAMS_B64).decode('utf-8'))
    now = int(time.time())
    since = int(params.get('since') or 0)
    until = int(params.get('until') or 0) or now + 60

    insp = Inspection(since, until)
    insp.guard('identity', insp.identity)
    seen = insp.guard('tptrace', insp.tptrace) or {}
    insp.guard('histories', insp.histories, seen)
    insp.guard('history_settings', insp.history_settings)
    insp.guard('sudo', insp.sudo)
    insp.guard('apt', insp.apt)
    insp.guard('logins', insp.logins)
    insp.guard('services', insp.services)
    insp.guard('fail2ban', insp.fail2ban)
    insp.guard('files', insp.files)
    # Checks last: the trace above is read before any command of the teacher runs.
    insp.guard('checks', insp.checks, params.get('checks') or [])
    sys.stdout.write(json.dumps(insp.finish(), ensure_ascii=True, separators=(',', ':')))
    sys.stdout.write('\n')


if __name__ == '__main__':
    main()
