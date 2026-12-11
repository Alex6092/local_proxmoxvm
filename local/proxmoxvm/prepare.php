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
 * Teacher page: preparation of the course VMs. Scripts of the course, run as
 * root in every course VM (or one), progress per VM, and restore of a VM to
 * the snapshot taken after a preparation.
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/formslib.php');

use local_proxmoxvm\course_vm;
use local_proxmoxvm\form\prepscript_form;
use local_proxmoxvm\prep\runner;
use local_proxmoxvm\vm_manager;

$courseid = required_param('id', PARAM_INT);
$scriptid = optional_param('scriptid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/proxmoxvm:preparevms', $context);

$pageurl = new moodle_url('/local/proxmoxvm/prepare.php', ['id' => $course->id]);
$courseurl = new moodle_url('/local/proxmoxvm/course.php', ['id' => $course->id]);
$scripturl = function(int $id) use ($pageurl): moodle_url {
    return new moodle_url($pageurl, ['scriptid' => $id]);
};

$PAGE->set_url($scriptid ? $scripturl($scriptid) : $pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('prep', 'local_proxmoxvm') . ' | ' . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));

$success = \core\output\notification::NOTIFY_SUCCESS;
$settings = course_vm::get_settings($course->id);
$script = $scriptid ? runner::get_script($course->id, $scriptid) : null;
if ($scriptid && !$script) {
    redirect($pageurl, get_string('prep_noscript', 'local_proxmoxvm'), null, \core\output\notification::NOTIFY_ERROR);
}

/**
 * Show a confirmation page and stop.
 *
 * @param string $message
 * @param moodle_url $continue
 * @param moodle_url $cancel
 */
function local_proxmoxvm_prepare_confirm(string $message, moodle_url $continue, moodle_url $cancel): void {
    global $OUTPUT;
    echo $OUTPUT->header();
    echo $OUTPUT->confirm($message, $continue, $cancel);
    echo $OUTPUT->footer();
    exit;
}

/**
 * Badge of a run status.
 *
 * @param \stdClass $run
 * @return string HTML.
 */
function local_proxmoxvm_prepare_badge(\stdClass $run): string {
    $status = runner::is_stale($run) ? 'stale' : (string) $run->status;
    $classes = [
        runner::STATUS_OK => 'bg-success',
        runner::STATUS_RUNNING => 'bg-info',
        runner::STATUS_QUEUED => 'bg-secondary',
        runner::STATUS_FAILED => 'bg-danger',
        runner::STATUS_TIMEOUT => 'bg-danger',
        runner::STATUS_ERROR => 'bg-danger',
    ];
    $label = get_string_manager()->string_exists('prep_status_' . $status, 'local_proxmoxvm')
        ? get_string('prep_status_' . $status, 'local_proxmoxvm') : s($status);
    return html_writer::span($label, 'badge ' . ($classes[$status] ?? 'bg-warning text-dark'));
}

/**
 * Ready course VMs of the course.
 *
 * @param int $courseid
 * @return \stdClass[]
 */
function local_proxmoxvm_prepare_ready_vms(int $courseid): array {
    return array_filter(course_vm::get_vms($courseid), function($vm) {
        return $vm->provisionstate === vm_manager::STATE_READY && !empty($vm->vmid);
    });
}

// -- Actions. -----------------------------------------------------------------

if ($action === 'edit') {
    $form = new prepscript_form(new moodle_url($pageurl), ['courseid' => $course->id, 'scriptid' => $scriptid]);
    if ($form->is_cancelled()) {
        redirect($script ? $scripturl($scriptid) : $pageurl);
    }
    if ($data = $form->get_data()) {
        $content = $form->get_file_content('scriptfile');
        if ($content === false || $content === '') {
            $content = (string) $data->content;
        }
        $id = runner::save_script($course->id, $scriptid, (string) $data->name, $content, (string) $data->args,
            (int) $data->timeoutmin * MINSECS, !empty($data->snapshot), (int) $USER->id);
        redirect($scripturl($id), get_string('changessaved'), null, $success);
    }
    if ($script) {
        $form->set_data([
            'id' => $course->id,
            'scriptid' => $script->id,
            'action' => 'edit',
            'name' => $script->name,
            'content' => $script->content,
            'args' => $script->args,
            'timeoutmin' => (int) round($script->timeout / MINSECS),
            'snapshot' => (int) $script->snapshot,
        ]);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string($script ? 'prep_edit' : 'prep_add', 'local_proxmoxvm'));
    echo html_writer::div(get_string('prep_form_intro', 'local_proxmoxvm'), 'text-muted mb-3');
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

if ($action && confirm_sesskey()) {
    if (empty($settings->enabled)) {
        redirect($pageurl);
    }

    if ($action === 'delete' && $script) {
        if (!$confirm) {
            local_proxmoxvm_prepare_confirm(get_string('prep_confirmdelete', 'local_proxmoxvm', s($script->name)),
                new moodle_url($pageurl, ['action' => 'delete', 'scriptid' => $script->id, 'confirm' => 1,
                    'sesskey' => sesskey()]), $scripturl($script->id));
        }
        runner::delete_script($course->id, (int) $script->id);
        redirect($pageurl, get_string('prep_deleted', 'local_proxmoxvm'), null, $success);

    } else if (($action === 'launchall' || $action === 'launchvm') && $script) {
        if ($action === 'launchvm') {
            $recordid = required_param('recordid', PARAM_INT);
            $vms = array_filter(local_proxmoxvm_prepare_ready_vms($course->id), function($vm) use ($recordid) {
                return (int) $vm->id === $recordid;
            });
            if (!$vms) {
                redirect($scripturl($script->id), get_string('prep_novm', 'local_proxmoxvm'), null,
                    \core\output\notification::NOTIFY_ERROR);
            }
        } else {
            $vms = local_proxmoxvm_prepare_ready_vms($course->id);
        }
        if (!$confirm) {
            $running = count(array_filter($vms, function($vm) {
                return ($vm->status ?? '') === 'running';
            }));
            $a = (object) [
                'name' => s($script->name),
                'total' => count($vms),
                'running' => $running,
                'stopped' => count($vms) - $running,
                'maxwake' => max(1, (int) get_config('local_proxmoxvm', 'maxwake') ?: 4),
                'minutes' => (int) round($script->timeout / MINSECS),
            ];
            $message = html_writer::div(get_string('prep_confirmlaunch', 'local_proxmoxvm', $a), 'mb-2')
                . html_writer::div(get_string('prep_confirmlaunch_detail', 'local_proxmoxvm', $a), 'mb-2');
            if (!empty($script->snapshot)) {
                $message .= html_writer::div(get_string('prep_confirmlaunch_snapshot', 'local_proxmoxvm',
                    s(runner::snapshot_name($script->name))), 'mb-2');
            }
            if ($running) {
                $message .= html_writer::div(get_string('prep_confirmlaunch_running', 'local_proxmoxvm'), 'mb-2');
            }
            $params = ['action' => $action, 'scriptid' => $script->id, 'confirm' => 1, 'sesskey' => sesskey()];
            if ($action === 'launchvm') {
                $params['recordid'] = $recordid;
            }
            local_proxmoxvm_prepare_confirm($message, new moodle_url($pageurl, $params), $scripturl($script->id));
        }
        $stats = runner::launch($script, $vms, (int) $USER->id);
        redirect($scripturl($script->id), get_string('prep_launched', 'local_proxmoxvm', (object) $stats), null, $success);

    } else if ($action === 'restore' || $action === 'restoreall') {
        $snap = required_param('snap', PARAM_ALPHANUMEXT);
        $snapshots = runner::snapshots($course->id);
        // A VM being prepared is left alone: restoring it would cut the script.
        $active = runner::active_runs($course->id);
        $targets = [];
        foreach (local_proxmoxvm_prepare_ready_vms($course->id) as $vm) {
            if (isset($snapshots[(int) $vm->id][$snap]) && !isset($active[(int) $vm->id])) {
                $targets[(int) $vm->id] = $vm;
            }
        }
        if ($action === 'restore') {
            $recordid = required_param('recordid', PARAM_INT);
            $targets = isset($targets[$recordid]) ? [$recordid => $targets[$recordid]] : [];
        }
        if (!$targets) {
            redirect($pageurl, get_string('prep_nosnapshot', 'local_proxmoxvm', s($snap)), null,
                \core\output\notification::NOTIFY_ERROR);
        }
        if (!$confirm) {
            if ($action === 'restore') {
                $vm = reset($targets);
                $owner = $DB->get_record('user', ['id' => $vm->userid]);
                $message = get_string('prep_confirmrestore', 'local_proxmoxvm', (object) [
                    'snap' => s($snap), 'user' => $owner ? fullname($owner) : '#' . $vm->userid]);
                $params = ['action' => 'restore', 'recordid' => $vm->id];
            } else {
                $message = get_string('prep_confirmrestoreall', 'local_proxmoxvm', (object) [
                    'snap' => s($snap), 'count' => count($targets)]);
                $params = ['action' => 'restoreall'];
            }
            local_proxmoxvm_prepare_confirm($message, new moodle_url($pageurl, $params + ['snap' => $snap,
                'confirm' => 1, 'sesskey' => sesskey()]), $pageurl);
        }
        foreach ($targets as $vm) {
            vm_manager::request_rollback((int) $vm->id, $snap);
        }
        redirect($pageurl, get_string('prep_restorequeued', 'local_proxmoxvm', count($targets)), null, $success);
    }
    redirect($pageurl);
}

// -- Display. -----------------------------------------------------------------

$strdatetime = get_string('strftimedatetimeshort', 'langconfig');
$vms = course_vm::get_vms($course->id);
$owners = [];
$userids = array_map(function($vm) {
    return (int) $vm->userid;
}, $vms);
if ($userids) {
    $owners = $DB->get_records_list('user', 'id', array_unique($userids));
}
usort($vms, function($a, $b) use ($owners) {
    $na = isset($owners[$a->userid]) ? $owners[$a->userid]->lastname . ' ' . $owners[$a->userid]->firstname : '';
    $nb = isset($owners[$b->userid]) ? $owners[$b->userid]->lastname . ' ' . $owners[$b->userid]->firstname : '';
    return core_text::strtolower($na) <=> core_text::strtolower($nb);
});
$ownername = function(\stdClass $vm) use ($owners): string {
    return isset($owners[$vm->userid]) ? fullname($owners[$vm->userid]) : '#' . $vm->userid;
};
$vmcell = function(\stdClass $vm): string {
    return ($vm->vmid ?: '—') . ($vm->name ? html_writer::div(s($vm->name), 'small text-muted') : '');
};
$powercell = function(\stdClass $vm): string {
    if ($vm->provisionstate !== vm_manager::STATE_READY) {
        return get_string('state_' . $vm->provisionstate, 'local_proxmoxvm');
    }
    $key = in_array($vm->status, ['running', 'stopped'], true) ? $vm->status : 'unknown';
    return html_writer::span(get_string('status_' . $key, 'local_proxmoxvm'),
        $key === 'running' ? 'badge bg-success' : 'badge bg-secondary');
};

echo $OUTPUT->header();

if (empty($settings->enabled)) {
    echo $OUTPUT->heading(get_string('prep', 'local_proxmoxvm'));
    echo $OUTPUT->notification(get_string('prep_coursevmsoff', 'local_proxmoxvm'), 'warning');
    echo html_writer::link($courseurl, get_string('prep_back', 'local_proxmoxvm'));
    echo $OUTPUT->footer();
    exit;
}

// -- One script: details, launch, progress per VM. ----------------------------

if ($script) {
    echo $OUTPUT->heading(get_string('prep_script_heading', 'local_proxmoxvm', s($script->name)));
    echo html_writer::div(html_writer::link($pageurl, get_string('prep_backlist', 'local_proxmoxvm')), 'mb-3');

    $editor = $DB->get_record('user', ['id' => $script->usermodified]);
    $argcount = count(runner::split_args((string) $script->args));
    $items = [
        get_string('prep_timeout', 'local_proxmoxvm') => get_string('numminutes', 'moodle',
            (int) round($script->timeout / MINSECS)),
        get_string('prep_args', 'local_proxmoxvm') => $argcount
            ? get_string('prep_args_count', 'local_proxmoxvm', $argcount) : get_string('none'),
        get_string('prep_snapshot', 'local_proxmoxvm') => !empty($script->snapshot)
            ? html_writer::tag('code', s(runner::snapshot_name($script->name))) : get_string('no'),
        get_string('prep_size', 'local_proxmoxvm') => display_size(strlen((string) $script->content)),
        get_string('trace_sha256', 'local_proxmoxvm') => html_writer::tag('code', s($script->sha256),
            ['class' => 'small']),
        get_string('prep_modified', 'local_proxmoxvm') => userdate($script->timemodified, $strdatetime)
            . ($editor ? ' — ' . s(fullname($editor)) : ''),
    ];
    $dl = '';
    foreach ($items as $label => $value) {
        $dl .= html_writer::tag('dt', $label, ['class' => 'col-sm-3'])
            . html_writer::tag('dd', $value, ['class' => 'col-sm-9']);
    }
    echo html_writer::tag('dl', $dl, ['class' => 'row']);
    echo html_writer::tag('details',
        html_writer::tag('summary', get_string('prep_showscript', 'local_proxmoxvm'))
        . html_writer::tag('pre', s($script->content), ['class' => 'border p-2 small bg-light mt-2']),
        ['class' => 'mb-3']);

    $buttons = $OUTPUT->single_button(new moodle_url($pageurl, ['action' => 'launchall', 'scriptid' => $script->id]),
        get_string('prep_launchall', 'local_proxmoxvm'), 'post', ['type' => 'primary']);
    $buttons .= ' ' . $OUTPUT->single_button(new moodle_url($pageurl, ['action' => 'edit', 'scriptid' => $script->id]),
        get_string('edit'), 'get');
    $buttons .= ' ' . $OUTPUT->single_button(new moodle_url($pageurl, ['action' => 'delete', 'scriptid' => $script->id]),
        get_string('delete'), 'post', ['type' => 'danger']);
    echo html_writer::div($buttons, 'd-flex flex-wrap gap-2 mb-2');
    echo html_writer::div(get_string('prep_launchall_desc', 'local_proxmoxvm'), 'form-text mb-4');

    echo $OUTPUT->heading(get_string('prep_progress', 'local_proxmoxvm'), 3);
    echo html_writer::div(html_writer::link($scripturl($script->id), get_string('prep_refresh', 'local_proxmoxvm')),
        'mb-2');

    $latest = runner::latest_runs($course->id, (int) $script->id);
    $launchers = [];
    $launcherids = array_unique(array_map(function($run) {
        return (int) $run->launchedby;
    }, $latest));
    if ($launcherids) {
        $launchers = $DB->get_records_list('user', 'id', $launcherids);
    }

    $table = new html_table();
    $table->head = [
        get_string('col_user', 'local_proxmoxvm'),
        get_string('field_vmid', 'local_proxmoxvm'),
        get_string('col_state', 'local_proxmoxvm'),
        get_string('prep_col_run', 'local_proxmoxvm'),
        get_string('trace_exitcode', 'local_proxmoxvm'),
        get_string('prep_col_duration', 'local_proxmoxvm'),
        get_string('prep_col_launched', 'local_proxmoxvm'),
        get_string('trace_output', 'local_proxmoxvm'),
        get_string('col_actions', 'local_proxmoxvm'),
    ];
    foreach ($vms as $vm) {
        if ($vm->provisionstate === vm_manager::STATE_DEPROVISIONING) {
            continue;
        }
        $run = $latest[(int) $vm->id] ?? null;
        $runcell = '—';
        $exitcell = '';
        $durationcell = '';
        $launchedcell = '';
        $outputcell = '';
        if ($run) {
            $runcell = local_proxmoxvm_prepare_badge($run);
            if (!empty($run->woke)) {
                $runcell .= ' ' . html_writer::span(get_string('prep_woke', 'local_proxmoxvm'), 'badge bg-info');
            }
            if ($run->snapshotname !== '') {
                $runcell .= html_writer::div(get_string('prep_snapshot_taken', 'local_proxmoxvm',
                    s($run->snapshotname)), 'small text-muted');
            }
            if ((string) $run->message !== '') {
                $runcell .= html_writer::div(s($run->message), 'small text-muted');
            }
            if ($run->sha256 !== $script->sha256) {
                $runcell .= html_writer::div(get_string('prep_oldversion', 'local_proxmoxvm'), 'small text-warning');
            }
            $exitcell = $run->exitcode !== null ? (string) (int) $run->exitcode : '';
            if ($run->timestarted && $run->timefinished) {
                $durationcell = format_time(max(1, $run->timefinished - $run->timestarted));
            }
            $launcher = $launchers[$run->launchedby] ?? null;
            $launchedcell = userdate($run->timecreated, $strdatetime)
                . ($launcher ? html_writer::div(s(fullname($launcher)), 'small text-muted') : '');
            if ((string) $run->output !== '') {
                $outputcell = html_writer::tag('details', html_writer::tag('summary', get_string('trace_view', 'local_proxmoxvm'))
                    . html_writer::tag('pre', s($run->output), ['class' => 'small border p-2 bg-light mt-1',
                        'style' => 'max-height: 30em; max-width: 60em; overflow: auto;']));
            }
        }
        $actions = '';
        if ($vm->provisionstate === vm_manager::STATE_READY && !empty($vm->vmid)) {
            $actions = $OUTPUT->single_button(new moodle_url($pageurl, ['action' => 'launchvm',
                'scriptid' => $script->id, 'recordid' => $vm->id]),
                get_string('prep_launchvm', 'local_proxmoxvm'), 'post', ['type' => 'secondary']);
        }
        $table->data[] = [s($ownername($vm)), $vmcell($vm), $powercell($vm), $runcell, $exitcell, $durationcell,
            $launchedcell, $outputcell, $actions];
    }
    if ($table->data) {
        echo html_writer::table($table);
    } else {
        echo html_writer::div(get_string('novmsyet', 'local_proxmoxvm'), 'alert alert-info');
    }
    echo $OUTPUT->footer();
    exit;
}

// -- Main view: scripts, VMs, restore. ----------------------------------------

echo $OUTPUT->heading(get_string('prep', 'local_proxmoxvm'));
echo html_writer::div(html_writer::link($courseurl, get_string('prep_back', 'local_proxmoxvm')), 'mb-3');
echo html_writer::div(get_string('prep_intro', 'local_proxmoxvm'), 'text-muted mb-3');

echo $OUTPUT->heading(get_string('prep_scripts', 'local_proxmoxvm'), 3);
$scripts = runner::get_scripts($course->id);
$summaries = runner::launch_summaries($course->id);
if (!$scripts) {
    echo html_writer::div(get_string('prep_noscripts', 'local_proxmoxvm'), 'alert alert-info');
} else {
    $table = new html_table();
    $table->head = [
        get_string('prep_name', 'local_proxmoxvm'),
        get_string('prep_snapshot', 'local_proxmoxvm'),
        get_string('prep_timeout', 'local_proxmoxvm'),
        get_string('prep_lastlaunch', 'local_proxmoxvm'),
        get_string('col_actions', 'local_proxmoxvm'),
    ];
    foreach ($scripts as $row) {
        $summary = $summaries[(int) $row->id] ?? null;
        $last = '—';
        if ($summary) {
            $last = userdate($summary['time'], $strdatetime) . html_writer::div(
                get_string('prep_summary', 'local_proxmoxvm', (object) $summary), 'small text-muted');
        }
        $table->data[] = [
            html_writer::link($scripturl((int) $row->id), s($row->name)),
            !empty($row->snapshot) ? html_writer::tag('code', s(runner::snapshot_name($row->name))) : get_string('no'),
            get_string('numminutes', 'moodle', (int) round($row->timeout / MINSECS)),
            $last,
            html_writer::link($scripturl((int) $row->id), get_string('prep_open', 'local_proxmoxvm'), ['class' => 'btn btn-secondary btn-sm']),
        ];
    }
    echo html_writer::table($table);
}
echo $OUTPUT->single_button(new moodle_url($pageurl, ['action' => 'edit']), get_string('prep_add', 'local_proxmoxvm'),
    'get', ['type' => 'primary']);

// VMs: last preparation and snapshots to restore.
echo $OUTPUT->heading(get_string('prep_vms', 'local_proxmoxvm'), 3, 'mt-4');
echo html_writer::div(get_string('prep_vms_desc', 'local_proxmoxvm'), 'text-muted mb-2');
$latest = runner::latest_runs($course->id);
$snapshots = runner::snapshots($course->id);

$restoreform = function(array $params, array $options, string $label) use ($pageurl): string {
    $html = html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false),
        'class' => 'd-flex flex-wrap gap-1 align-items-center']);
    $params['sesskey'] = sesskey();
    foreach ($params as $name => $value) {
        $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
    }
    $html .= html_writer::select($options, 'snap', '', false, ['class' => 'form-select form-select-sm w-auto']);
    $html .= html_writer::tag('button', $label, ['type' => 'submit', 'class' => 'btn btn-warning btn-sm']);
    return $html . html_writer::end_tag('form');
};

$table = new html_table();
$table->head = [
    get_string('col_user', 'local_proxmoxvm'),
    get_string('field_vmid', 'local_proxmoxvm'),
    get_string('col_state', 'local_proxmoxvm'),
    get_string('prep_col_last', 'local_proxmoxvm'),
    get_string('prep_col_restore', 'local_proxmoxvm'),
];
$allsnaps = [];
foreach ($vms as $vm) {
    if ($vm->provisionstate === vm_manager::STATE_DEPROVISIONING) {
        continue;
    }
    $run = $latest[(int) $vm->id] ?? null;
    $lastcell = '—';
    if ($run) {
        $lastcell = s($run->scriptname) . ' ' . local_proxmoxvm_prepare_badge($run)
            . html_writer::div(userdate($run->timecreated, $strdatetime), 'small text-muted');
    }
    $restorecell = '—';
    $snaps = $snapshots[(int) $vm->id] ?? [];
    if ($snaps && $vm->provisionstate === vm_manager::STATE_READY) {
        $options = [];
        foreach ($snaps as $name => $time) {
            $options[$name] = $name . ' (' . userdate($time, $strdatetime) . ')';
            $allsnaps[$name] = ($allsnaps[$name] ?? 0) + 1;
        }
        $restorecell = $restoreform(['id' => $course->id, 'action' => 'restore', 'recordid' => $vm->id], $options,
            get_string('prep_restore', 'local_proxmoxvm'));
    }
    $table->data[] = [s($ownername($vm)), $vmcell($vm), $powercell($vm), $lastcell, $restorecell];
}
if ($table->data) {
    echo html_writer::table($table);
} else {
    echo html_writer::div(get_string('novmsyet', 'local_proxmoxvm'), 'alert alert-info');
}

if ($allsnaps) {
    echo $OUTPUT->heading(get_string('prep_restoreall', 'local_proxmoxvm'), 4, 'mt-3');
    echo html_writer::div(get_string('prep_restoreall_desc', 'local_proxmoxvm'), 'text-muted mb-2');
    $options = [];
    foreach ($allsnaps as $name => $count) {
        $options[$name] = get_string('prep_restoreall_option', 'local_proxmoxvm', (object) ['snap' => $name,
            'count' => $count]);
    }
    echo $restoreform(['id' => $course->id, 'action' => 'restoreall'], $options,
        get_string('prep_restoreall_button', 'local_proxmoxvm'));
}

echo $OUTPUT->footer();
