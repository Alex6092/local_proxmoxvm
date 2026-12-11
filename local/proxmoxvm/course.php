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
 * Teacher page of a course: course VMs (one per student, e.g. for evaluated
 * labs), access switch, class hours, evaluation mode, templates, reset.
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_proxmoxvm\classhours;
use local_proxmoxvm\course_vm;
use local_proxmoxvm\proxmox\node_selector;
use local_proxmoxvm\trace\api as trace_api;
use local_proxmoxvm\vm_access;
use local_proxmoxvm\vm_manager;

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/proxmoxvm:managecourse', $context);

// Templates are infrastructure: only plugin managers (system) may change them.
$canadmin = has_capability('local/proxmoxvm:manage', context_system::instance());

$pageurl = new moodle_url('/local/proxmoxvm/course.php', ['id' => $course->id]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('coursevms', 'local_proxmoxvm') . ' | ' . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));

$action = optional_param('action', '', PARAM_ALPHANUMEXT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
$success = \core\output\notification::NOTIFY_SUCCESS;

/**
 * Show a confirmation page for a destructive action and stop.
 *
 * @param string $message
 * @param moodle_url $continue
 * @param moodle_url $cancel
 */
function local_proxmoxvm_course_confirm(string $message, moodle_url $continue, moodle_url $cancel): void {
    global $OUTPUT;
    echo $OUTPUT->header();
    echo $OUTPUT->confirm($message, $continue, $cancel);
    echo $OUTPUT->footer();
    exit;
}

if ($action && confirm_sesskey()) {
    $settings = course_vm::get_settings($course->id);

    if ($action === 'enable') {
        $count = course_vm::enable($course->id);
        redirect($pageurl, get_string('coursevms_enabledmsg', 'local_proxmoxvm', $count), null, $success);

    } else if ($action === 'disable') {
        if (!$confirm) {
            $count = count(array_filter(course_vm::get_vms($course->id), function($vm) {
                return $vm->provisionstate !== vm_manager::STATE_DEPROVISIONING;
            }));
            local_proxmoxvm_course_confirm(get_string('confirmdisablecoursevms', 'local_proxmoxvm', $count),
                new moodle_url($pageurl, ['action' => 'disable', 'confirm' => 1, 'sesskey' => sesskey()]), $pageurl);
        }
        $count = course_vm::disable($course->id);
        redirect($pageurl, get_string('coursevms_disabledmsg', 'local_proxmoxvm', $count), null, $success);

    } else if (empty($settings->enabled)) {
        // Every other action needs the feature on.
        redirect($pageurl);

    } else if ($action === 'accesson' || $action === 'accessoff') {
        course_vm::set_access($course->id, $action === 'accesson');
        redirect($pageurl, get_string($action === 'accesson' ? 'courseaccess_openedmsg' : 'courseaccess_closedmsg',
            'local_proxmoxvm'), null, $success);

    } else if ($action === 'exammode') {
        course_vm::set_exammode($course->id, (bool) optional_param('exammode', 0, PARAM_BOOL));
        redirect($pageurl, get_string('changessaved'), null, $success);

    } else if ($action === 'verify') {
        $on = (bool) optional_param('verifyenabled', 0, PARAM_BOOL);
        $count = course_vm::set_verify($course->id, $on);
        redirect($pageurl, $on ? get_string('labverify_savedmsg', 'local_proxmoxvm', $count) : get_string('changessaved'),
            null, $success);

    } else if ($action === 'installkit') {
        $count = course_vm::install_kit_all($course->id);
        redirect($pageurl, get_string('labverify_kitqueued', 'local_proxmoxvm', $count), null, $success);

    } else if ($action === 'nodemap') {
        require_capability('local/proxmoxvm:manage', context_system::instance());
        $raw = trim(optional_param('nodemap', '', PARAM_RAW));
        // Every non-comment line must be a valid node|template[|storage] line.
        $lines = array_filter(array_map('trim', preg_split('/\R/', $raw)), function($line) {
            return $line !== '' && strpos($line, '#') !== 0;
        });
        $parsed = node_selector::parse_node_map($raw);
        $valid = count($parsed) === count($lines);
        foreach ($parsed as $entry) {
            $valid = $valid && $entry->templateid > 0 && preg_match('/^[A-Za-z0-9.-]+$/', $entry->node);
        }
        if (!$valid) {
            redirect($pageurl, get_string('errornodemap', 'local_proxmoxvm'), null,
                \core\output\notification::NOTIFY_ERROR);
        }
        course_vm::set_nodemap($course->id, $raw);
        redirect($pageurl, get_string('changessaved'), null, $success);

    } else if ($action === 'sync') {
        $stats = course_vm::sync($course->id);
        redirect($pageurl, get_string('coursevms_syncedmsg', 'local_proxmoxvm', (object) $stats), null, $success);

    } else if ($action === 'resetall') {
        if (!$confirm) {
            local_proxmoxvm_course_confirm(get_string('confirmresetallcoursevms', 'local_proxmoxvm'),
                new moodle_url($pageurl, ['action' => 'resetall', 'confirm' => 1, 'sesskey' => sesskey()]), $pageurl);
        }
        $count = course_vm::reset_all($course->id);
        redirect($pageurl, get_string('coursevms_resetmsg', 'local_proxmoxvm', $count), null, $success);

    } else if ($action === 'resetvm') {
        $recordid = required_param('recordid', PARAM_INT);
        $record = $DB->get_record(vm_manager::TABLE, ['id' => $recordid, 'courseid' => $course->id], '*', MUST_EXIST);
        $owner = $DB->get_record('user', ['id' => $record->userid]);
        if (!$confirm) {
            local_proxmoxvm_course_confirm(
                get_string('confirmresetcoursevm', 'local_proxmoxvm', $owner ? fullname($owner) : '#' . $record->userid),
                new moodle_url($pageurl, ['action' => 'resetvm', 'recordid' => $record->id, 'confirm' => 1,
                    'sesskey' => sesskey()]), $pageurl);
        }
        if ($record->provisionstate === vm_manager::STATE_READY) {
            vm_manager::request_rollback((int) $record->id, vm_manager::SNAPSHOT_INITIAL);
        }
        redirect($pageurl, get_string('coursevms_resetmsg', 'local_proxmoxvm', 1), null, $success);
    }
    redirect($pageurl);
}

// -- Display. -----------------------------------------------------------------

$settings = course_vm::get_settings($course->id);
$now = time();
$strftime = get_string('strftimedaydatetime', 'langconfig');
$strtime = get_string('strftimetime', 'langconfig');

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('coursevms', 'local_proxmoxvm'));
echo html_writer::div(get_string('coursevms_intro', 'local_proxmoxvm'), 'text-muted mb-3');

if (!get_config('local_proxmoxvm', 'apihost') || !get_config('local_proxmoxvm', 'tokenid')) {
    echo $OUTPUT->notification(get_string('errornotconfigured', 'local_proxmoxvm'), 'warning');
}

$eligible = course_vm::get_eligible_userids($course->id);

if (empty($settings->enabled)) {
    echo html_writer::tag('p', get_string('coursevms_willcreate', 'local_proxmoxvm', count($eligible)));
    echo $OUTPUT->single_button(new moodle_url($pageurl, ['action' => 'enable']),
        get_string('coursevms_enable', 'local_proxmoxvm'), 'post', ['type' => 'primary']);
    echo $OUTPUT->footer();
    exit;
}

$access = new vm_access($now);
$vms = array_filter(course_vm::get_vms($course->id), function($vm) {
    return $vm->provisionstate !== vm_manager::STATE_DEPROVISIONING;
});

// -- Access switch and class hours. -------------------------------------------

echo $OUTPUT->heading(get_string('courseaccess', 'local_proxmoxvm'), 3);

$ison = !empty($settings->accessenabled);
$badge = html_writer::span(get_string($ison ? 'courseaccess_on' : 'courseaccess_off', 'local_proxmoxvm'),
    $ison ? 'badge bg-success' : 'badge bg-secondary');
if (!empty($settings->timeaccesschanged)) {
    $badge .= ' ' . html_writer::span(get_string('accessblockedsince', 'local_proxmoxvm',
        userdate($settings->timeaccesschanged, get_string('strftimedatetimeshort', 'langconfig'))), 'small text-muted');
}
echo html_writer::div(html_writer::tag('strong', get_string('courseaccess_switch', 'local_proxmoxvm') . ' : ') . $badge,
    'mb-2');
echo $OUTPUT->single_button(new moodle_url($pageurl, ['action' => $ison ? 'accessoff' : 'accesson']),
    get_string($ison ? 'courseaccess_turnoff' : 'courseaccess_turnon', 'local_proxmoxvm'), 'post',
    ['type' => $ison ? 'danger' : 'success']);

// Class hours of the course (local_classhours), course-wide view.
$hours = [];
$manageurl = classhours::manage_url($course->id);
try {
    if (!classhours::available()) {
        $hours[] = get_string('courseaccess_noplugin', 'local_proxmoxvm');
    } else if (!classhours::has_slots($course->id, $now)) {
        $hours[] = get_string('courseaccess_noslots', 'local_proxmoxvm');
    } else {
        $hours[] = get_string('courseaccess_withslots', 'local_proxmoxvm');
        $current = classhours::current_slot_any($course->id, $now);
        if ($current) {
            $hours[] = get_string('courseaccess_slotnow', 'local_proxmoxvm', userdate($current[1], $strtime));
        } else {
            $next = classhours::next_opening_any($course->id, $now);
            $hours[] = $next
                ? get_string('courseaccess_slotnext', 'local_proxmoxvm', userdate($next, $strftime))
                : get_string('courseaccess_slotnone', 'local_proxmoxvm');
        }
    }
} catch (\Throwable $e) {
    $hours[] = get_string('courseaccess_hourserror', 'local_proxmoxvm', s($e->getMessage()));
}
if ($manageurl) {
    $hours[] = html_writer::link($manageurl, get_string('courseaccess_editslots', 'local_proxmoxvm'));
}

$ready = array_filter($vms, function($vm) {
    return $vm->provisionstate === vm_manager::STATE_READY;
});
$opencount = count(array_filter($ready, function($vm) use ($access) {
    return $access->is_open($vm);
}));
$hours[] = html_writer::tag('strong', get_string('courseaccess_opencount', 'local_proxmoxvm',
    (object) ['open' => $opencount, 'total' => count($ready)]));

echo html_writer::div(implode('<br>', $hours), 'alert alert-info mt-3');

// -- Evaluation mode. ---------------------------------------------------------

echo $OUTPUT->heading(get_string('exammode', 'local_proxmoxvm'), 3);
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false), 'class' => 'mb-4']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'exammode']);
echo html_writer::start_div('form-check mb-2');
echo html_writer::checkbox('exammode', 1, !empty($settings->exammode), get_string('exammode_label', 'local_proxmoxvm'),
    ['class' => 'form-check-input', 'id' => 'local_proxmoxvm_exammode'], ['class' => 'form-check-label']);
echo html_writer::end_div();
echo html_writer::div(get_string('exammode_desc', 'local_proxmoxvm'), 'form-text mb-2');
echo html_writer::tag('button', get_string('savechanges'), ['type' => 'submit', 'class' => 'btn btn-secondary']);
echo html_writer::end_tag('form');

// -- Lab verification. --------------------------------------------------------

echo $OUTPUT->heading(get_string('labverify', 'local_proxmoxvm'), 3);
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false), 'class' => 'mb-2']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'verify']);
echo html_writer::start_div('form-check mb-2');
echo html_writer::checkbox('verifyenabled', 1, !empty($settings->verifyenabled),
    get_string('labverify_label', 'local_proxmoxvm'),
    ['class' => 'form-check-input', 'id' => 'local_proxmoxvm_verifyenabled'], ['class' => 'form-check-label']);
echo html_writer::end_div();
echo html_writer::div(get_string('labverify_desc', 'local_proxmoxvm'), 'form-text mb-2');
echo html_writer::tag('button', get_string('savechanges'), ['type' => 'submit', 'class' => 'btn btn-secondary']);
echo html_writer::end_tag('form');
if (!empty($settings->verifyenabled)) {
    $kitok = count(array_filter($ready, function($vm) {
        return !trace_api::kit_outdated($vm);
    }));
    echo html_writer::div(get_string('labverify_kitcount', 'local_proxmoxvm',
        (object) ['ok' => $kitok, 'total' => count($ready)]), 'mt-2 mb-2');
    echo $OUTPUT->single_button(new moodle_url($pageurl, ['action' => 'installkit']),
        get_string('labverify_installkit', 'local_proxmoxvm'), 'post', ['type' => 'secondary']);
    echo html_writer::div(get_string('labverify_installkit_desc', 'local_proxmoxvm'), 'form-text mb-4');
} else {
    echo html_writer::div('', 'mb-4');
}

// -- VM preparation. ----------------------------------------------------------

if (has_capability('local/proxmoxvm:preparevms', $context)) {
    echo $OUTPUT->heading(get_string('prep', 'local_proxmoxvm'), 3);
    echo html_writer::div(get_string('prep_course_desc', 'local_proxmoxvm'), 'mb-2');
    echo $OUTPUT->single_button(new moodle_url('/local/proxmoxvm/prepare.php', ['id' => $course->id]),
        get_string('prep_openpage', 'local_proxmoxvm'), 'get', ['type' => 'secondary']);
    echo html_writer::div('', 'mb-4');
}

// -- Students' VMs. -----------------------------------------------------------

echo $OUTPUT->heading(get_string('coursevms_list', 'local_proxmoxvm'), 3);

$owners = [];
$userids = array_unique(array_merge($eligible, array_map(function($vm) {
    return (int) $vm->userid;
}, $vms)));
if ($userids) {
    $owners = $DB->get_records_list('user', 'id', $userids);
}
$withvm = [];
foreach ($vms as $vm) {
    $withvm[(int) $vm->userid] = true;
}
$missing = array_diff($eligible, array_keys($withvm));
if ($missing) {
    echo html_writer::div(get_string('coursevms_missing', 'local_proxmoxvm', count($missing)), 'alert alert-warning');
    echo $OUTPUT->single_button(new moodle_url($pageurl, ['action' => 'sync']),
        get_string('coursevms_createmissing', 'local_proxmoxvm'), 'post', ['type' => 'primary']);
}

if (!$vms) {
    echo html_writer::div(get_string('novmsyet', 'local_proxmoxvm'), 'alert alert-info');
} else {
    // Order by student name.
    usort($vms, function($a, $b) use ($owners) {
        $na = isset($owners[$a->userid]) ? $owners[$a->userid]->lastname . ' ' . $owners[$a->userid]->firstname : '';
        $nb = isset($owners[$b->userid]) ? $owners[$b->userid]->lastname . ' ' . $owners[$b->userid]->firstname : '';
        return core_text::strtolower($na) <=> core_text::strtolower($nb);
    });

    $table = new html_table();
    $table->head = [
        get_string('col_user', 'local_proxmoxvm'),
        get_string('field_vmid', 'local_proxmoxvm'),
        get_string('col_node', 'local_proxmoxvm'),
        get_string('col_state', 'local_proxmoxvm'),
        get_string('field_ip', 'local_proxmoxvm'),
        get_string('col_access', 'local_proxmoxvm'),
        get_string('col_traces', 'local_proxmoxvm'),
        get_string('col_actions', 'local_proxmoxvm'),
    ];
    $tracecounts = trace_api::count_traces($course->id);
    foreach ($vms as $vm) {
        $owner = $owners[$vm->userid] ?? null;
        $isready = $vm->provisionstate === vm_manager::STATE_READY;

        $state = get_string('state_' . $vm->provisionstate, 'local_proxmoxvm');
        if ($isready) {
            $statuskey = in_array($vm->status, ['running', 'stopped'], true) ? $vm->status : 'unknown';
            $state = html_writer::span(get_string('status_' . $statuskey, 'local_proxmoxvm'),
                $statuskey === 'running' ? 'badge bg-success' : 'badge bg-secondary');
        } else if ($vm->provisionstate === vm_manager::STATE_ERROR && !empty($vm->lasterror)) {
            $state .= html_writer::div(s(shorten_text($vm->lasterror, 120)), 'small text-danger');
        }

        $reason = $access->reason($vm);
        if ($reason === '') {
            $accesscell = html_writer::span(get_string('accessopen', 'local_proxmoxvm'), 'badge bg-success');
            $until = $access->closes_at($vm);
            if ($until) {
                $accesscell .= ' ' . html_writer::span(get_string('accessuntil', 'local_proxmoxvm',
                    userdate($until, $strtime)), 'small text-muted');
            }
        } else {
            $accesscell = html_writer::span(get_string('accessreason_' . $reason, 'local_proxmoxvm'),
                'badge bg-secondary');
        }

        $actions = '';
        if ($isready) {
            $actions = $OUTPUT->single_button(
                new moodle_url($pageurl, ['action' => 'resetvm', 'recordid' => $vm->id]),
                get_string('resetvm', 'local_proxmoxvm'), 'post', ['type' => 'warning']);
        }

        $tracecell = html_writer::link(
            new moodle_url('/local/proxmoxvm/trace.php', ['id' => $course->id, 'userid' => $vm->userid]),
            get_string('traces_count', 'local_proxmoxvm', (int) ($tracecounts[$vm->userid] ?? 0)));
        if (!empty($settings->verifyenabled) && $isready) {
            $tracecell .= html_writer::div(get_string(trace_api::kit_outdated($vm) ? 'labverify_kitmissing'
                : 'labverify_kitok', 'local_proxmoxvm'), 'small text-muted');
        }

        $table->data[] = [
            $owner ? fullname($owner) : '#' . $vm->userid,
            ($vm->vmid ?: '—') . ($vm->name ? html_writer::div(s($vm->name), 'small text-muted') : ''),
            $vm->node ?: '—',
            $state,
            $vm->ipaddress ? html_writer::tag('code', s($vm->ipaddress)) : '—',
            $accesscell,
            $tracecell,
            $actions,
        ];
    }
    echo html_writer::table($table);
    echo html_writer::div(get_string('coursevms_statusnote', 'local_proxmoxvm'), 'small text-muted mb-4');
}

// -- Templates. ---------------------------------------------------------------

echo $OUTPUT->heading(get_string('coursetemplates', 'local_proxmoxvm'), 3);
$nodemap = trim((string) $settings->nodemap);
if ($canadmin) {
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false), 'class' => 'mb-4']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'nodemap']);
    echo html_writer::tag('textarea', s($nodemap), ['name' => 'nodemap', 'rows' => 4, 'cols' => 60,
        'class' => 'form-control font-monospace mb-2', 'placeholder' => 'pve-node1|9100|local-lvm']);
    echo html_writer::div(get_string('coursetemplates_desc', 'local_proxmoxvm'), 'form-text mb-2');
    echo html_writer::tag('button', get_string('savechanges'), ['type' => 'submit', 'class' => 'btn btn-secondary']);
    echo html_writer::end_tag('form');
} else {
    echo html_writer::tag('p', get_string($nodemap === '' ? 'coursetemplates_global' : 'coursetemplates_custom',
        'local_proxmoxvm'));
}

// -- Reset and disable. -------------------------------------------------------

echo $OUTPUT->heading(get_string('coursevms_maintenance', 'local_proxmoxvm'), 3);
echo html_writer::div(get_string('coursevms_resetall_desc', 'local_proxmoxvm'), 'mb-2');
echo $OUTPUT->single_button(new moodle_url($pageurl, ['action' => 'resetall']),
    get_string('coursevms_resetall', 'local_proxmoxvm'), 'post', ['type' => 'warning']);
echo html_writer::div(get_string('coursevms_disable_desc', 'local_proxmoxvm'), 'mt-3 mb-2');
echo $OUTPUT->single_button(new moodle_url($pageurl, ['action' => 'disable']),
    get_string('coursevms_disable', 'local_proxmoxvm'), 'post', ['type' => 'danger']);

echo $OUTPUT->footer();
