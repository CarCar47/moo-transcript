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
 * Page 2 section form
 *
 * @package   gradereport_transcript
 * @copyright 2025 COR4EDU
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace gradereport_transcript\forms;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Page 2 section form
 *
 * Form for adding/editing page 2 sections (policies, custom sections).
 * For placeholder types (grading_scale, symbols), the content textarea
 * is replaced with an informational link to their management page.
 *
 * @package   gradereport_transcript
 * @copyright 2025 COR4EDU
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class policy_form extends \moodleform {

    /**
     * Form definition
     */
    public function definition() {
        global $CFG;

        $mform = $this->_form;

        // Custom data passed from management page.
        $schoolid = $this->_customdata['schoolid'] ?? 0;
        $policytype = $this->_customdata['policytype'] ?? 'custom';

        // Hidden fields.
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('hidden', 'schoolid');
        $mform->setType('schoolid', PARAM_INT);
        $mform->setDefault('schoolid', $schoolid);

        $mform->addElement('hidden', 'policytype');
        $mform->setType('policytype', PARAM_ALPHANUMEXT);
        $mform->setDefault('policytype', $policytype);

        // Section: Section Definition.
        $mform->addElement('header', 'policyheader',
            get_string('sectiondefinition', 'gradereport_transcript'));

        // Title (required).
        $mform->addElement('text', 'title',
            get_string('sectiontitle', 'gradereport_transcript'), ['size' => 60]);
        $mform->setType('title', PARAM_TEXT);
        $mform->addRule('title', get_string('required'), 'required', null, 'client');
        $mform->addHelpButton('title', 'sectiontitle', 'gradereport_transcript');

        // Content textarea - hide for placeholder types (grading_scale, symbols).
        $isplaceholder = in_array($policytype, ['grading_scale', 'symbols']);

        if ($isplaceholder) {
            // For grading_scale and symbols, show an info message with link to management page.
            $managepage = ($policytype === 'grading_scale')
                ? 'managegradescale' : 'managesymbols';
            $managefile = ($policytype === 'grading_scale')
                ? 'manage_gradescale.php' : 'manage_symbols.php';
            $manageurl = new \moodle_url('/grade/report/transcript/' . $managefile,
                ['schoolid' => $schoolid]);
            $mform->addElement('static', 'contentinfo',
                get_string('sectioncontent', 'gradereport_transcript'),
                get_string('placeholdersectioninfo', 'gradereport_transcript',
                    \html_writer::link($manageurl, get_string($managepage, 'gradereport_transcript'))));
        } else {
            $mform->addElement('textarea', 'content',
                get_string('sectioncontent', 'gradereport_transcript'),
                ['rows' => 8, 'cols' => 80, 'style' => 'width: 100%; max-width: 800px;']);
            $mform->setType('content', PARAM_RAW);
            $mform->addHelpButton('content', 'sectioncontent', 'gradereport_transcript');
        }

        // Sort order.
        $mform->addElement('text', 'sortorder',
            get_string('sortorder', 'gradereport_transcript'), ['size' => 5]);
        $mform->setType('sortorder', PARAM_INT);
        $mform->setDefault('sortorder', 0);
        $mform->addHelpButton('sortorder', 'sortorder', 'gradereport_transcript');

        // Action buttons.
        $this->add_action_buttons();
    }

    /**
     * Form validation
     *
     * @param array $data Form data
     * @param array $files Form files
     * @return array Errors
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);

        // Validate title is not empty.
        if (empty(trim($data['title']))) {
            $errors['title'] = get_string('required');
        }

        return $errors;
    }
}
