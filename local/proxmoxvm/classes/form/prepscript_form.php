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

namespace local_proxmoxvm\form;

use local_proxmoxvm\prep\runner;

defined('MOODLE_INTERNAL') || die();

/**
 * Add or edit a preparation script of a course. The page that uses it loads
 * lib/formslib.php first.
 *
 * Custom data: courseid, scriptid (0 = new).
 *
 * @package    local_proxmoxvm
 * @copyright  2026 Alexandre Gremont
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class prepscript_form extends \moodleform {

    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id', (int) $this->_customdata['courseid']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'scriptid', (int) $this->_customdata['scriptid']);
        $mform->setType('scriptid', PARAM_INT);
        $mform->addElement('hidden', 'action', 'edit');
        $mform->setType('action', PARAM_ALPHA);

        $mform->addElement('text', 'name', get_string('prep_name', 'local_proxmoxvm'),
            ['maxlength' => 40, 'size' => 30]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addHelpButton('name', 'prep_name', 'local_proxmoxvm');

        $mform->addElement('textarea', 'content', get_string('prep_content', 'local_proxmoxvm'),
            ['rows' => 20, 'cols' => 100, 'wrap' => 'off', 'class' => 'font-monospace', 'spellcheck' => 'false']);
        $mform->setType('content', PARAM_RAW);
        $mform->addHelpButton('content', 'prep_content', 'local_proxmoxvm');

        $mform->addElement('filepicker', 'scriptfile', get_string('prep_file', 'local_proxmoxvm'), null,
            ['accepted_types' => '*', 'maxbytes' => runner::MAX_SCRIPT_BYTES]);
        $mform->addHelpButton('scriptfile', 'prep_file', 'local_proxmoxvm');

        $mform->addElement('passwordunmask', 'args', get_string('prep_args', 'local_proxmoxvm'), ['size' => 50]);
        $mform->setType('args', PARAM_RAW);
        $mform->addHelpButton('args', 'prep_args', 'local_proxmoxvm');

        $mform->addElement('text', 'timeoutmin', get_string('prep_timeout', 'local_proxmoxvm'), ['size' => 4]);
        $mform->setType('timeoutmin', PARAM_INT);
        $mform->setDefault('timeoutmin', (int) (runner::DEFAULT_TIMEOUT / MINSECS));
        $mform->addHelpButton('timeoutmin', 'prep_timeout', 'local_proxmoxvm');

        $mform->addElement('advcheckbox', 'snapshot', get_string('prep_snapshot', 'local_proxmoxvm'),
            get_string('prep_snapshot_label', 'local_proxmoxvm'));
        $mform->addHelpButton('snapshot', 'prep_snapshot', 'local_proxmoxvm');

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * Validation: name usable as a snapshot name and unique in the course,
     * script present, small enough and text, sensible time limit.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        global $DB;
        $errors = parent::validation($data, $files);
        $courseid = (int) $this->_customdata['courseid'];
        $scriptid = (int) $this->_customdata['scriptid'];

        $name = trim((string) ($data['name'] ?? ''));
        $snap = runner::snapshot_name($name);
        if ($name === '' || $snap === '') {
            $errors['name'] = get_string('prep_error_name', 'local_proxmoxvm');
        } else if (runner::is_reserved_snapshot($snap)) {
            $errors['name'] = get_string('prep_error_reserved', 'local_proxmoxvm', $snap);
        } else {
            foreach ($DB->get_records(runner::SCRIPTS, ['courseid' => $courseid], '', 'id, name') as $other) {
                if ((int) $other->id !== $scriptid
                        && strtolower(runner::snapshot_name((string) $other->name)) === strtolower($snap)) {
                    $errors['name'] = get_string('prep_error_duplicate', 'local_proxmoxvm', s($other->name));
                    break;
                }
            }
        }

        $content = (string) ($data['content'] ?? '');
        $uploaded = $this->get_draft_files('scriptfile');
        if ($uploaded) {
            $file = reset($uploaded);
            $content = $file->get_filesize() > runner::MAX_SCRIPT_BYTES ? str_repeat('#', runner::MAX_SCRIPT_BYTES + 1)
                : (string) $file->get_content();
        }
        $error = runner::validate_content(runner::normalize_content($content));
        if ($error !== null) {
            $errors[$uploaded ? 'scriptfile' : 'content'] = get_string($error, 'local_proxmoxvm', runner::MAX_SCRIPT_BYTES);
        }

        if (\core_text::strlen((string) ($data['args'] ?? '')) > runner::MAX_ARGS_LENGTH) {
            $errors['args'] = get_string('prep_error_args', 'local_proxmoxvm', runner::MAX_ARGS_LENGTH);
        }

        $minutes = (int) ($data['timeoutmin'] ?? 0);
        $max = (int) (runner::max_timeout() / MINSECS);
        if ($minutes < 1 || $minutes > $max) {
            $errors['timeoutmin'] = get_string('prep_error_timeout', 'local_proxmoxvm', $max);
        }
        return $errors;
    }
}
