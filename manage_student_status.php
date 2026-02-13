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
 * Manage student status and dates per program
 *
 * @package   gradereport_transcript
 * @copyright 2025 COR4EDU
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../../config.php');

defined('MOODLE_INTERNAL') || die();

require_login();

$userid = required_param('userid', PARAM_INT);
$programid = required_param('programid', PARAM_INT);

// Require manage capability.
$systemcontext = context_system::instance();
require_capability('gradereport/transcript:manage', $systemcontext);

// Load user and program.
$user = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
$program = $DB->get_record('gradereport_transcript_programs', ['id' => $programid], '*', MUST_EXIST);

// Set up page.
$PAGE->set_url(new moodle_url('/grade/report/transcript/manage_student_status.php', [
    'userid' => $userid,
    'programid' => $programid
]));
$PAGE->set_context($systemcontext);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('managestatus', 'gradereport_transcript'));
$PAGE->set_heading(get_string('managestatus', 'gradereport_transcript'));

// Return URL.
$returnurl = new moodle_url('/grade/report/transcript/view_student_transcripts.php', ['userid' => $userid]);

// Load existing status record (if any).
$record = $DB->get_record('gradereport_transcript_studentstatus', [
    'userid' => $userid,
    'programid' => $programid
]);

// Prepare form custom data.
$customdata = [
    'userid' => $userid,
    'programid' => $programid,
    'record' => $record ?: new stdClass()
];

// Instantiate form.
require_once($CFG->dirroot . '/grade/report/transcript/classes/forms/student_status_form.php');
$mform = new \gradereport_transcript\forms\student_status_form(null, $customdata);

// Set existing data.
if ($record) {
    $mform->set_data([
        'completionstatus' => $record->completionstatus,
        'userid' => $userid,
        'programid' => $programid
    ]);
}

// Handle form submission.
if ($mform->is_cancelled()) {
    redirect($returnurl);

} else if ($data = $mform->get_data()) {
    // Process dates.
    $programstartdate = \gradereport_transcript\forms\student_status_form::process_us_date($data, 'programstartdate');
    $graduationdate = \gradereport_transcript\forms\student_status_form::process_us_date($data, 'graduationdate');
    $withdrawndate = \gradereport_transcript\forms\student_status_form::process_us_date($data, 'withdrawndate');

    if ($record) {
        // Update existing record.
        $record->completionstatus = $data->completionstatus;
        $record->programstartdate = $programstartdate;
        $record->graduationdate = ($data->completionstatus === 'graduated') ? $graduationdate : null;
        $record->withdrawndate = ($data->completionstatus === 'withdrawn') ? $withdrawndate : null;
        $record->timemodified = time();

        $DB->update_record('gradereport_transcript_studentstatus', $record);
    } else {
        // Insert new record.
        $newrecord = new stdClass();
        $newrecord->userid = $userid;
        $newrecord->programid = $programid;
        $newrecord->completionstatus = $data->completionstatus;
        $newrecord->programstartdate = $programstartdate;
        $newrecord->graduationdate = ($data->completionstatus === 'graduated') ? $graduationdate : null;
        $newrecord->withdrawndate = ($data->completionstatus === 'withdrawn') ? $withdrawndate : null;
        $newrecord->timecreated = time();
        $newrecord->timemodified = time();

        $DB->insert_record('gradereport_transcript_studentstatus', $newrecord);
    }

    redirect($returnurl, get_string('statussaved', 'gradereport_transcript'),
        null, \core\output\notification::NOTIFY_SUCCESS);
}

// Display page.
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managestatus', 'gradereport_transcript'));

// Show student and program context.
echo html_writer::start_div('alert alert-info mb-4');
echo html_writer::tag('p', html_writer::tag('strong',
    get_string('studentname', 'gradereport_transcript') . ': ') . fullname($user));
echo html_writer::tag('p', html_writer::tag('strong',
    get_string('programname', 'gradereport_transcript') . ': ') . format_string($program->name));
echo html_writer::end_div();

$mform->display();

echo $OUTPUT->footer();
