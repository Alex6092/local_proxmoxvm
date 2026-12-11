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

/**
 * Teacher page: inspections of a student's course VM (lab verification).
 * Lists the logged inspections, shows one in detail, and queues a manual
 * inspection.
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_proxmoxvm\course_vm;
use local_proxmoxvm\task\inspect_vm;
use local_proxmoxvm\trace\api as trace_api;

$courseid = required_param('id', PARAM_INT);
$userid = required_param('userid', PARAM_INT);
$traceid = optional_param('traceid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/proxmoxvm:managecourse', $context);

$student = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], '*', MUST_EXIST);
$pageurl = new moodle_url('/local/proxmoxvm/trace.php', ['id' => $course->id, 'userid' => $userid]);
$courseurl = new moodle_url('/local/proxmoxvm/course.php', ['id' => $course->id]);

$PAGE->set_url($traceid ? new moodle_url($pageurl, ['traceid' => $traceid]) : $pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('traces', 'local_proxmoxvm') . ' | ' . fullname($student));
$PAGE->set_heading(format_string($course->fullname));

$enabled = trace_api::is_enabled($course->id);
$record = course_vm::get_user_vm($course->id, $userid);

// Manual inspection: queued, it runs in the background (the VM may be started).
if ($action === 'inspect' && confirm_sesskey()) {
    if (!$enabled || !$record) {
        redirect($pageurl, get_string('labverify_off', 'local_proxmoxvm'), null,
            \core\output\notification::NOTIFY_ERROR);
    }
    $days = optional_param('days', 7, PARAM_INT);
    $from = $days > 0 ? time() - $days * DAYSECS : (int) $record->timecreated;
    $task = new inspect_vm();
    $task->set_custom_data([
        'courseid' => $course->id,
        'userid' => $userid,
        'from' => max(0, $from),
        'requestedby' => (int) $USER->id,
        'queued' => time(),
    ]);
    \core\task\manager::queue_adhoc_task($task);
    redirect($pageurl, get_string('trace_inspectqueued', 'local_proxmoxvm'), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

$strdatetime = get_string('strftimedatetimeshort', 'langconfig');
$strfull = get_string('strftimedatetime', 'langconfig');
$strseconds = '%d/%m/%Y %H:%M:%S';

/**
 * Label of a status, purpose or event kind ("?" when unknown).
 *
 * @param string $prefix String prefix (trace_status_, trace_purpose_, trace_kind_).
 * @param string $value
 * @return string
 */
function local_proxmoxvm_trace_label(string $prefix, string $value): string {
    $sm = get_string_manager();
    return $sm->string_exists($prefix . $value, 'local_proxmoxvm')
        ? get_string($prefix . $value, 'local_proxmoxvm') : s($value);
}

/**
 * Badge of an inspection status.
 *
 * @param string $status
 * @return string
 */
function local_proxmoxvm_trace_status_badge(string $status): string {
    $class = $status === trace_api::STATUS_OK ? 'bg-success'
        : ($status === trace_api::STATUS_ERROR || $status === trace_api::STATUS_NOAGENT ? 'bg-danger' : 'bg-secondary');
    return html_writer::span(local_proxmoxvm_trace_label('trace_status_', $status), 'badge ' . $class);
}

/**
 * Readable label of a collector flag ("history_disabled:/root/.bashrc"...).
 *
 * @param string $flag
 * @return string HTML.
 */
function local_proxmoxvm_trace_flag(string $flag): string {
    $parts = explode(':', $flag, 2);
    $label = local_proxmoxvm_trace_label('trace_flag_', $parts[0]);
    return $label . (isset($parts[1]) ? ' ' . html_writer::tag('code', s($parts[1])) : '');
}

/**
 * Who asked for an inspection.
 *
 * @param string $initiator
 * @return string HTML.
 */
function local_proxmoxvm_trace_initiator(string $initiator): string {
    global $DB;
    if (preg_match('/^manual:(\d+)$/', $initiator, $m)) {
        $user = $DB->get_record('user', ['id' => (int) $m[1]]);
        return $user ? s(fullname($user)) : s($initiator);
    }
    return s($initiator);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('traces_of', 'local_proxmoxvm', fullname($student)));
echo html_writer::div(html_writer::link($courseurl, get_string('traces_back', 'local_proxmoxvm')), 'mb-3');
echo html_writer::div(get_string('traces_intro', 'local_proxmoxvm'), 'text-muted mb-3');

// -- Manual inspection. -------------------------------------------------------

if (!$enabled) {
    echo $OUTPUT->notification(get_string('labverify_off', 'local_proxmoxvm'), 'info');
} else if (!$record) {
    echo $OUTPUT->notification(get_string('trace_status_novm', 'local_proxmoxvm'), 'info');
} else {
    // An inspection of this student already waiting in the queue?
    $pending = false;
    try {
        foreach (\core\task\manager::get_adhoc_tasks(inspect_vm::class) as $task) {
            $data = $task->get_custom_data();
            if ((int) ($data->courseid ?? 0) === (int) $course->id && (int) ($data->userid ?? 0) === $userid) {
                $pending = true;
                break;
            }
        }
    } catch (\Throwable $e) {
        $pending = false;
    }
    if ($pending) {
        echo $OUTPUT->notification(get_string('trace_pending', 'local_proxmoxvm'), 'info');
    }

    $options = [
        1 => get_string('trace_since_days', 'local_proxmoxvm', 1),
        7 => get_string('trace_since_days', 'local_proxmoxvm', 7),
        30 => get_string('trace_since_days', 'local_proxmoxvm', 30),
        0 => get_string('trace_since_creation', 'local_proxmoxvm'),
    ];
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false),
        'class' => 'd-flex flex-wrap align-items-center gap-2 mb-2']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'inspect']);
    echo html_writer::label(get_string('trace_window', 'local_proxmoxvm'), 'local_proxmoxvm_days', false,
        ['class' => 'mb-0']);
    echo html_writer::select($options, 'days', 7, false, ['id' => 'local_proxmoxvm_days', 'class' => 'form-select w-auto']);
    echo html_writer::tag('button', get_string('trace_inspectnow', 'local_proxmoxvm'),
        ['type' => 'submit', 'class' => 'btn btn-primary']);
    echo html_writer::end_tag('form');
    echo html_writer::div(get_string('trace_inspectnow_desc', 'local_proxmoxvm'), 'form-text mb-4');
}

// -- Log of the inspections. --------------------------------------------------

$traces = trace_api::get_traces($course->id, $userid);
echo $OUTPUT->heading(get_string('traces_list', 'local_proxmoxvm'), 3);
if (!$traces) {
    echo html_writer::div(get_string('traces_none', 'local_proxmoxvm'), 'alert alert-info');
} else {
    $table = new html_table();
    $table->head = [
        get_string('trace_collected', 'local_proxmoxvm'),
        get_string('trace_purpose', 'local_proxmoxvm'),
        get_string('trace_initiator', 'local_proxmoxvm'),
        get_string('trace_window', 'local_proxmoxvm'),
        get_string('trace_status', 'local_proxmoxvm'),
        '',
    ];
    foreach ($traces as $row) {
        $status = local_proxmoxvm_trace_status_badge((string) $row->status);
        if (!empty($row->woke)) {
            $status .= ' ' . html_writer::span(get_string('trace_woke', 'local_proxmoxvm'), 'badge bg-info');
        }
        if (!empty($row->errormessage)) {
            $status .= html_writer::div(s(shorten_text($row->errormessage, 120)), 'small text-muted');
        }
        $link = (int) $row->id === $traceid
            ? html_writer::span(get_string('trace_shown', 'local_proxmoxvm'), 'text-muted')
            : html_writer::link(new moodle_url($pageurl, ['traceid' => $row->id]),
                get_string('trace_view', 'local_proxmoxvm'));
        $table->data[] = [
            userdate($row->timecollected, $strdatetime),
            local_proxmoxvm_trace_label('trace_purpose_', (string) $row->purpose),
            local_proxmoxvm_trace_initiator((string) $row->initiator),
            userdate($row->timefrom, $strdatetime) . ' → ' . userdate($row->timeto, $strdatetime),
            $status,
            $link,
        ];
    }
    echo html_writer::table($table);
}

// -- One inspection in detail. ------------------------------------------------

$trace = $traceid ? trace_api::get_trace($traceid) : null;
if ($trace && ((int) $trace['row']->courseid !== (int) $course->id || (int) $trace['row']->userid !== $userid)) {
    $trace = null;
}

if ($trace) {
    $row = $trace['row'];
    $result = $trace['result'];
    $vm = (array) ($result['vm'] ?? []);

    echo $OUTPUT->heading(get_string('trace_detail', 'local_proxmoxvm',
        userdate($row->timecollected, $strfull)), 3, 'mt-4');

    // Summary.
    $items = [
        get_string('trace_status', 'local_proxmoxvm') => local_proxmoxvm_trace_status_badge((string) $row->status)
            . (!empty($result['message']) ? ' ' . s($result['message']) : ''),
        get_string('trace_vm', 'local_proxmoxvm') => s(($vm['name'] ?? '') . ' (' . ($vm['vmid'] ?? $row->vmid) . ')'),
        get_string('trace_hostname', 'local_proxmoxvm') => html_writer::tag('code', s($vm['hostname'] ?? '')),
        get_string('field_ip', 'local_proxmoxvm') => s(implode(', ', (array) ($vm['ips'] ?? []))),
        get_string('trace_os', 'local_proxmoxvm') => s($vm['os'] ?? ''),
        get_string('trace_users', 'local_proxmoxvm') => s(implode(', ', (array) ($vm['users'] ?? []))),
        get_string('trace_kit', 'local_proxmoxvm') => !empty($vm['tptrace'])
            ? get_string('trace_kit_version', 'local_proxmoxvm', (int) $vm['tptrace'])
            : get_string('trace_kit_none', 'local_proxmoxvm'),
        get_string('trace_window', 'local_proxmoxvm') => userdate($row->timefrom, $strdatetime) . ' → '
            . userdate($row->timeto, $strdatetime)
            . (!empty($result['prepared']['name']) ? html_writer::div(get_string('trace_afterprep', 'local_proxmoxvm',
                s($result['prepared']['name'])), 'small text-muted') : ''),
        get_string('trace_woke', 'local_proxmoxvm') => get_string(!empty($row->woke) ? 'yes' : 'no'),
        get_string('trace_sha256', 'local_proxmoxvm') => html_writer::tag('code', s($row->sha256), ['class' => 'small']),
    ];
    $dl = '';
    foreach ($items as $label => $value) {
        $dl .= html_writer::tag('dt', $label, ['class' => 'col-sm-3']) . html_writer::tag('dd', $value ?: '—',
            ['class' => 'col-sm-9']);
    }
    echo html_writer::tag('dl', $dl, ['class' => 'row']);

    // Collector flags and statistics.
    $flags = (array) ($result['flags'] ?? []);
    $stats = (array) ($result['stats'] ?? []);
    if ($flags || $stats) {
        $lines = array_map(function($flag) {
            return local_proxmoxvm_trace_flag((string) $flag);
        }, $flags);
        foreach ($stats as $key => $value) {
            $lines[] = local_proxmoxvm_trace_label('trace_stat_', (string) $key) . ' : ' . (int) $value;
        }
        echo html_writer::div(html_writer::tag('strong', get_string('trace_flags', 'local_proxmoxvm'))
            . html_writer::alist($lines), 'alert alert-warning');
    }

    // Teacher's checks.
    $checks = (array) ($result['checks'] ?? []);
    if ($checks) {
        echo $OUTPUT->heading(get_string('trace_checks', 'local_proxmoxvm'), 4);
        $table = new html_table();
        $table->head = [
            get_string('trace_check', 'local_proxmoxvm'),
            get_string('trace_exitcode', 'local_proxmoxvm'),
            get_string('trace_output', 'local_proxmoxvm'),
        ];
        foreach ($checks as $id => $check) {
            $check = (array) $check;
            $name = html_writer::tag('strong', s($id));
            if (!empty($check['cmd']) && strpos($check['cmd'], "\n") === false && strlen($check['cmd']) <= 300) {
                $name .= html_writer::div(html_writer::tag('code', s($check['cmd'])), 'small');
            } else if (!empty($check['cmd'])) {
                // Analysis script: folded.
                $name .= html_writer::tag('details', html_writer::tag('summary', get_string('trace_script', 'local_proxmoxvm'),
                    ['class' => 'small']) . html_writer::tag('pre', s($check['cmd']),
                    ['class' => 'small mb-0', 'style' => 'max-height:20rem;overflow:auto;']));
            }
            if (!empty($check['skipped'])) {
                $code = get_string('trace_check_skipped', 'local_proxmoxvm');
            } else if (!empty($check['timeout'])) {
                $code = get_string('trace_check_timeout', 'local_proxmoxvm');
            } else {
                $code = (string) (int) ($check['exitcode'] ?? 0) . html_writer::div((int) ($check['ms'] ?? 0) . ' ms',
                    'small text-muted');
            }
            $output = '';
            foreach (['stdout', 'stderr'] as $stream) {
                if (isset($check[$stream]) && $check[$stream] !== '') {
                    $output .= html_writer::tag('pre', s($check[$stream]),
                        ['class' => 'mb-1 small' . ($stream === 'stderr' ? ' text-danger' : ''),
                         'style' => 'max-height:12rem;overflow:auto;white-space:pre-wrap;']);
                }
            }
            $table->data[] = [$name, $code, $output ?: '—'];
        }
        echo html_writer::table($table);
    }

    // Timeline.
    $events = (array) ($result['events'] ?? []);
    echo $OUTPUT->heading(get_string('trace_timeline', 'local_proxmoxvm', count($events)), 4);
    if ($events) {
        $table = new html_table();
        $table->head = [
            get_string('trace_time', 'local_proxmoxvm'),
            get_string('trace_kind', 'local_proxmoxvm'),
            get_string('col_user', 'local_proxmoxvm'),
            get_string('trace_event', 'local_proxmoxvm'),
        ];
        foreach ($events as $event) {
            $event = (array) $event;
            $text = html_writer::tag('code', s($event['text'] ?? ''), ['style' => 'white-space:pre-wrap;']);
            $extra = [];
            foreach (['pwd', 'tty'] as $key) {
                if (!empty($event[$key]) && $event[$key] !== 'none') {
                    $extra[] = s($event[$key]);
                }
            }
            if (!empty($event['source'])) {
                $extra[] = s($event['source']);
            }
            if ($extra) {
                $text .= html_writer::div(implode(' · ', $extra), 'small text-muted');
            }
            $table->data[] = [
                userdate((int) ($event['t'] ?? 0), $strseconds),
                local_proxmoxvm_trace_label('trace_kind_', (string) ($event['kind'] ?? '')),
                s($event['user'] ?? ''),
                $text,
            ];
        }
        echo html_writer::div(html_writer::table($table), '', ['style' => 'max-height:40rem;overflow:auto;']);
    } else {
        echo html_writer::div(get_string('trace_noevents', 'local_proxmoxvm'), 'text-muted mb-3');
    }

    // Shell histories (files) and their untimed lines.
    $histories = (array) ($result['histories'] ?? []);
    if ($histories) {
        echo $OUTPUT->heading(get_string('trace_histories', 'local_proxmoxvm'), 4);
        $table = new html_table();
        $table->head = [
            get_string('col_user', 'local_proxmoxvm'),
            get_string('trace_path', 'local_proxmoxvm'),
            get_string('trace_hist_lines', 'local_proxmoxvm'),
            get_string('trace_hist_timed', 'local_proxmoxvm'),
            get_string('trace_hist_inwindow', 'local_proxmoxvm'),
            get_string('trace_hist_untimed', 'local_proxmoxvm'),
        ];
        foreach ($histories as $meta) {
            $meta = (array) $meta;
            $path = html_writer::tag('code', s($meta['path'] ?? ''));
            if (empty($meta['exists'])) {
                $path .= ' ' . html_writer::span(get_string('trace_hist_missing', 'local_proxmoxvm'), 'badge bg-secondary');
            } else if (!empty($meta['devnull'])) {
                $path .= ' ' . html_writer::span('/dev/null', 'badge bg-danger');
            }
            $table->data[] = [s($meta['user'] ?? ''), $path, (int) ($meta['lines'] ?? 0), (int) ($meta['timed'] ?? 0),
                (int) ($meta['inwindow'] ?? 0), (int) ($meta['untimed'] ?? 0)];
        }
        echo html_writer::table($table);
    }

    $untimed = (array) ($result['untimed'] ?? []);
    if ($untimed) {
        $lines = array_map(function($item) {
            $item = (array) $item;
            return ($item['user'] ?? '') . ' $ ' . ($item['text'] ?? '');
        }, $untimed);
        echo html_writer::tag('details',
            html_writer::tag('summary', get_string('trace_untimed', 'local_proxmoxvm', count($untimed)))
            . html_writer::tag('pre', s(implode("\n", $lines)), ['class' => 'small mt-2',
                'style' => 'max-height:30rem;overflow:auto;']), ['class' => 'mb-3']);
    }

    // Files modified in the window.
    $files = (array) ($result['files'] ?? []);
    if ($files) {
        $table = new html_table();
        $table->head = [
            get_string('trace_time', 'local_proxmoxvm'),
            get_string('trace_path', 'local_proxmoxvm'),
            get_string('trace_owner', 'local_proxmoxvm'),
            get_string('trace_size', 'local_proxmoxvm'),
        ];
        foreach ($files as $file) {
            $file = (array) $file;
            $table->data[] = [userdate((int) ($file['t'] ?? 0), $strdatetime), html_writer::tag('code', s($file['path'] ?? '')),
                s($file['owner'] ?? ''), display_size((int) ($file['size'] ?? 0))];
        }
        echo html_writer::tag('details',
            html_writer::tag('summary', get_string('trace_files', 'local_proxmoxvm', count($files)))
            . html_writer::div(html_writer::table($table), 'mt-2', ['style' => 'max-height:30rem;overflow:auto;']),
            ['class' => 'mb-3']);
    }

    // Collector errors.
    $errors = (array) ($result['errors'] ?? []);
    if ($errors) {
        echo html_writer::tag('details',
            html_writer::tag('summary', get_string('trace_errors', 'local_proxmoxvm', count($errors)))
            . html_writer::tag('pre', s(implode("\n", array_map('strval', $errors))), ['class' => 'small mt-2']),
            ['class' => 'mb-3']);
    }
}

echo $OUTPUT->footer();
