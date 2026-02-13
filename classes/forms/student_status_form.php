<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Student status and dates form
 *
 * @package   gradereport_transcript
 * @copyright 2025 COR4EDU
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace gradereport_transcript\forms;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for managing student status and dates per program
 */
class student_status_form extends \moodleform {

    /**
     * Form definition
     */
    public function definition() {
        $mform = $this->_form;
        $customdata = $this->_customdata;

        // Student and Program info header.
        $mform->addElement('header', 'statusheader', get_string('studentstatusanddates', 'gradereport_transcript'));

        // Completion status (required).
        $completionstatuses = [
            '' => get_string('select'),
            'active' => get_string('completionstatus_active', 'gradereport_transcript'),
            'graduated' => get_string('completionstatus_graduated', 'gradereport_transcript'),
            'withdrawn' => get_string('completionstatus_withdrawn', 'gradereport_transcript')
        ];
        $mform->addElement('select', 'completionstatus',
            get_string('completionstatus', 'gradereport_transcript'), $completionstatuses);
        $mform->addHelpButton('completionstatus', 'completionstatus', 'gradereport_transcript');
        $mform->addRule('completionstatus', get_string('required'), 'required', null, 'client');

        // Program start date (required for all statuses).
        $this->add_us_date_selector('programstartdate', get_string('programstartdate', 'gradereport_transcript'));
        $mform->addHelpButton('programstartdate_group', 'programstartdate', 'gradereport_transcript');
        $this->set_us_date_default('programstartdate', $customdata['record']->programstartdate ?? null);

        // Graduation date (only visible when status = graduated).
        $this->add_us_date_selector('graduationdate', get_string('graduationdate', 'gradereport_transcript'));
        $mform->addHelpButton('graduationdate_group', 'graduationdate', 'gradereport_transcript');
        $this->set_us_date_default('graduationdate', $customdata['record']->graduationdate ?? null);
        $mform->hideIf('graduationdate_group', 'completionstatus', 'neq', 'graduated');

        // Withdrawn date / Last Day of Attendance (only visible when status = withdrawn).
        $this->add_us_date_selector('withdrawndate', get_string('withdrawndate', 'gradereport_transcript'));
        $mform->addHelpButton('withdrawndate_group', 'withdrawndate', 'gradereport_transcript');
        $this->set_us_date_default('withdrawndate', $customdata['record']->withdrawndate ?? null);
        $mform->hideIf('withdrawndate_group', 'completionstatus', 'neq', 'withdrawn');

        // Hidden fields.
        $mform->addElement('hidden', 'userid', $customdata['userid']);
        $mform->setType('userid', PARAM_INT);

        $mform->addElement('hidden', 'programid', $customdata['programid']);
        $mform->setType('programid', PARAM_INT);

        // Action buttons.
        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * Add US-format date selector (Month/Day/Year with optional checkbox)
     *
     * @param string $name Field name
     * @param string $label Field label
     */
    private function add_us_date_selector($name, $label) {
        $mform = $this->_form;

        // Create date group elements: checkbox, month, day, year.
        $elements = [];

        // Optional checkbox.
        $elements[] = $mform->createElement('advcheckbox', $name . '_enabled', '', get_string('enable'), [], [0, 1]);

        // Month dropdown (01-12).
        $months = ['' => get_string('month', 'form')];
        for ($i = 1; $i <= 12; $i++) {
            $months[sprintf('%02d', $i)] = userdate(mktime(0, 0, 0, $i, 1, 2000), '%B');
        }
        $elements[] = $mform->createElement('select', $name . '_month', '', $months);

        // Day dropdown (01-31).
        $days = ['' => get_string('day', 'form')];
        for ($i = 1; $i <= 31; $i++) {
            $days[$i] = $i;
        }
        $elements[] = $mform->createElement('select', $name . '_day', '', $days);

        // Year dropdown (1900-2050).
        $years = ['' => get_string('year', 'form')];
        for ($i = 1900; $i <= 2050; $i++) {
            $years[$i] = $i;
        }
        $elements[] = $mform->createElement('select', $name . '_year', '', $years);

        // Add group.
        $mform->addGroup($elements, $name . '_group', $label, ' ', false);
    }

    /**
     * Set default values for US-format date field from timestamp
     *
     * @param string $name Field name
     * @param int|null $timestamp Timestamp value
     */
    private function set_us_date_default($name, $timestamp) {
        $mform = $this->_form;

        if (!empty($timestamp)) {
            $mform->setDefault($name . '_enabled', 1);
            $mform->setDefault($name . '_month', sprintf('%02d', date('m', $timestamp)));
            $mform->setDefault($name . '_day', date('j', $timestamp));
            $mform->setDefault($name . '_year', date('Y', $timestamp));
        } else {
            // Default year to 2026 for new entries.
            $mform->setDefault($name . '_year', 2026);
        }
    }

    /**
     * Process US-format date fields from form data
     *
     * @param object $data Form data
     * @param string $name Field name
     * @return int|null Timestamp or null
     */
    public static function process_us_date($data, $name) {
        $enabled = $name . '_enabled';
        $month = $name . '_month';
        $day = $name . '_day';
        $year = $name . '_year';

        if (empty($data->$enabled) || empty($data->$month) || empty($data->$day) || empty($data->$year)) {
            return null;
        }

        return mktime(0, 0, 0, (int)$data->$month, (int)$data->$day, (int)$data->$year);
    }

    /**
     * Form validation
     *
     * @param array $data Form data
     * @param array $files Form files
     * @return array Errors array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);

        // Completion status is required.
        if (empty($data['completionstatus'])) {
            $errors['completionstatus'] = get_string('required');
        }

        // Program start date is always required.
        if (empty($data['programstartdate_enabled']) || empty($data['programstartdate_month']) ||
            empty($data['programstartdate_day']) || empty($data['programstartdate_year'])) {
            $errors['programstartdate_group'] = get_string('required');
        }

        // Graduation date required when status is graduated.
        if (!empty($data['completionstatus']) && $data['completionstatus'] === 'graduated') {
            if (empty($data['graduationdate_enabled']) || empty($data['graduationdate_month']) ||
                empty($data['graduationdate_day']) || empty($data['graduationdate_year'])) {
                $errors['graduationdate_group'] = get_string('required');
            }
        }

        // Withdrawn date required when status is withdrawn.
        if (!empty($data['completionstatus']) && $data['completionstatus'] === 'withdrawn') {
            if (empty($data['withdrawndate_enabled']) || empty($data['withdrawndate_month']) ||
                empty($data['withdrawndate_day']) || empty($data['withdrawndate_year'])) {
                $errors['withdrawndate_group'] = get_string('required');
            }
        }

        return $errors;
    }
}
