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
 * Academic policies / page 2 section management page
 *
 * @package   gradereport_transcript
 * @copyright 2025 COR4EDU
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->libdir . '/tablelib.php');

defined('MOODLE_INTERNAL') || die();

admin_externalpage_setup('gradereporttranscriptpolicies');

$action   = optional_param('action', '', PARAM_ALPHA);
$policyid = optional_param('id', 0, PARAM_INT);
$schoolid = optional_param('schoolid', 0, PARAM_INT);
$confirm  = optional_param('confirm', 0, PARAM_BOOL);

// Set page URL with parameters.
$pageurl = new moodle_url('/grade/report/transcript/manage_policies.php');
if ($action) {
    $pageurl->param('action', $action);
}
if ($policyid) {
    $pageurl->param('id', $policyid);
}
if ($schoolid) {
    $pageurl->param('schoolid', $schoolid);
}
$PAGE->set_url($pageurl);
$PAGE->set_title(get_string('managepolicies', 'gradereport_transcript'));
$PAGE->set_heading(get_string('managepolicies', 'gradereport_transcript'));

$returnurl = new moodle_url('/grade/report/transcript/manage_policies.php', ['schoolid' => $schoolid]);

// Handle delete action.
if ($action === 'delete' && $policyid) {
    require_sesskey();

    if ($confirm) {
        $DB->delete_records('gradereport_transcript_policies', ['id' => $policyid]);

        redirect($returnurl, get_string('sectiondeleted', 'gradereport_transcript'), null,
            \core\output\notification::NOTIFY_SUCCESS);
    } else {
        // Show confirmation page.
        echo $OUTPUT->header();
        echo $OUTPUT->heading(get_string('deletesection', 'gradereport_transcript'));

        $policy = $DB->get_record('gradereport_transcript_policies', ['id' => $policyid], '*', MUST_EXIST);

        echo $OUTPUT->confirm(
            get_string('deletesectionconfirm', 'gradereport_transcript', $policy->title),
            new moodle_url('/grade/report/transcript/manage_policies.php', [
                'action'   => 'delete',
                'id'       => $policyid,
                'schoolid' => $schoolid,
                'confirm'  => 1,
                'sesskey'  => sesskey(),
            ]),
            $returnurl
        );

        echo $OUTPUT->footer();
        exit;
    }
}

// Handle move up / move down actions.
if (($action === 'moveup' || $action === 'movedown') && $policyid) {
    require_sesskey();

    $current = $DB->get_record('gradereport_transcript_policies', ['id' => $policyid], '*', MUST_EXIST);
    $schoolid = $current->schoolid;

    // Get all sections for this school sorted by sortorder.
    $sections = $DB->get_records('gradereport_transcript_policies',
        ['schoolid' => $schoolid], 'sortorder ASC, id ASC');
    $sectionids = array_keys($sections);
    $currentindex = array_search($policyid, $sectionids);

    if ($action === 'moveup' && $currentindex > 0) {
        $swapid = $sectionids[$currentindex - 1];
        $swapsort = $sections[$swapid]->sortorder;
        $currentsort = $current->sortorder;
        // If they have the same sortorder, adjust.
        if ($swapsort == $currentsort) {
            $swapsort = $currentsort - 1;
        }
        $DB->set_field('gradereport_transcript_policies', 'sortorder', $swapsort, ['id' => $policyid]);
        $DB->set_field('gradereport_transcript_policies', 'sortorder', $currentsort, ['id' => $swapid]);
    } else if ($action === 'movedown' && $currentindex < count($sectionids) - 1) {
        $swapid = $sectionids[$currentindex + 1];
        $swapsort = $sections[$swapid]->sortorder;
        $currentsort = $current->sortorder;
        if ($swapsort == $currentsort) {
            $swapsort = $currentsort + 1;
        }
        $DB->set_field('gradereport_transcript_policies', 'sortorder', $swapsort, ['id' => $policyid]);
        $DB->set_field('gradereport_transcript_policies', 'sortorder', $currentsort, ['id' => $swapid]);
    }

    $returnurl = new moodle_url('/grade/report/transcript/manage_policies.php', ['schoolid' => $schoolid]);
    redirect($returnurl);
}

// Handle reset to defaults.
if ($schoolid && $action === 'reset' && confirm_sesskey()) {
    $DB->delete_records('gradereport_transcript_policies', ['schoolid' => $schoolid]);
    require_once($CFG->dirroot . '/grade/report/transcript/db/upgrade.php');
    gradereport_transcript_create_default_policies($schoolid);

    $returnurl = new moodle_url('/grade/report/transcript/manage_policies.php', ['schoolid' => $schoolid]);
    redirect($returnurl, get_string('policiesreset', 'gradereport_transcript'), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

// Handle add/edit actions.
if ($action === 'add' || $action === 'edit') {
    // Require schoolid for add/edit.
    if (!$schoolid && !$policyid) {
        throw new moodle_exception('schoolidrequired', 'gradereport_transcript');
    }

    // Determine policytype for form.
    $policytype = 'custom';
    if ($action === 'edit' && $policyid) {
        $policy = $DB->get_record('gradereport_transcript_policies', ['id' => $policyid], '*', MUST_EXIST);
        $schoolid = $policy->schoolid;
        $policytype = $policy->policytype;
    }

    // Create form URL.
    $formurl = new moodle_url('/grade/report/transcript/manage_policies.php', [
        'action'   => $action,
        'schoolid' => $schoolid,
    ]);
    if ($policyid) {
        $formurl->param('id', $policyid);
    }

    // Pass custom data to form.
    $customdata = ['schoolid' => $schoolid, 'policytype' => $policytype];
    $mform = new \gradereport_transcript\forms\policy_form($formurl, $customdata);

    // Form cancelled.
    if ($mform->is_cancelled()) {
        redirect($returnurl);
    }

    // Form submitted.
    $data = $mform->get_data();
    if ($data) {
        $data->timemodified = time();

        // For placeholder types, content is always NULL.
        if (in_array($data->policytype, ['grading_scale', 'symbols'])) {
            $data->content = null;
        }

        if ($action === 'edit' && $policyid) {
            // Update existing section.
            $data->id = $policyid;
            $DB->update_record('gradereport_transcript_policies', $data);

            redirect($returnurl, get_string('sectionupdated', 'gradereport_transcript'), null,
                \core\output\notification::NOTIFY_SUCCESS);
        } else {
            // Insert new section.
            $data->timecreated = time();
            $DB->insert_record('gradereport_transcript_policies', $data);

            redirect($returnurl, get_string('sectionadded', 'gradereport_transcript'), null,
                \core\output\notification::NOTIFY_SUCCESS);
        }
    }

    // Display form.
    echo $OUTPUT->header();

    $school = $DB->get_record('gradereport_transcript_schools', ['id' => $schoolid], 'name', MUST_EXIST);
    echo $OUTPUT->heading(get_string('managepolicies', 'gradereport_transcript') . ': ' . format_string($school->name));

    if ($action === 'edit') {
        echo $OUTPUT->heading(get_string('editsection', 'gradereport_transcript'), 3);
        $mform->set_data($policy);
    } else {
        echo $OUTPUT->heading(get_string('addsection', 'gradereport_transcript'), 3);
        // Auto-set sort order to next available value.
        $maxsort = $DB->get_field_sql(
            'SELECT MAX(sortorder) FROM {gradereport_transcript_policies} WHERE schoolid = ?',
            [$schoolid]);
        $mform->set_data(['sortorder' => ($maxsort ?? 0) + 10]);
    }

    $mform->display();
    echo $OUTPUT->footer();
    exit;
}

// Display sections list (default view).
echo $OUTPUT->header();

// School selector dropdown.
$schools = $DB->get_records('gradereport_transcript_schools', null, 'name ASC');
if (empty($schools)) {
    echo html_writer::div(
        get_string('noschools', 'gradereport_transcript'),
        'alert alert-warning'
    );
    echo $OUTPUT->footer();
    exit;
}

echo html_writer::start_div('mb-3');
echo html_writer::tag('label', get_string('selectschool', 'gradereport_transcript') . ': ', ['for' => 'schoolselector']);
echo html_writer::start_tag('select', ['id' => 'schoolselector', 'class' => 'custom-select']);
echo html_writer::tag('option', get_string('choosedots'), ['value' => '']);
foreach ($schools as $school) {
    $selected = ($school->id == $schoolid) ? ['selected' => 'selected'] : [];
    echo html_writer::tag('option', format_string($school->name), array_merge(['value' => $school->id], $selected));
}
echo html_writer::end_tag('select');
echo html_writer::end_div();

// JavaScript for school selector.
$PAGE->requires->js_amd_inline("
    require(['jquery'], function($) {
        $('#schoolselector').change(function() {
            var schoolid = $(this).val();
            if (schoolid) {
                window.location.href = '" . (new moodle_url('/grade/report/transcript/manage_policies.php'))->out(false) . "?schoolid=' + schoolid;
            }
        });
    });
");

if (!$schoolid) {
    echo $OUTPUT->footer();
    exit;
}

$school = $DB->get_record('gradereport_transcript_schools', ['id' => $schoolid], 'name', MUST_EXIST);
echo $OUTPUT->heading(get_string('managepolicies', 'gradereport_transcript') . ': ' . format_string($school->name));

// Description.
echo html_writer::tag('p', get_string('policiesdescription', 'gradereport_transcript'));

// Add Custom Section button.
$addurl = new moodle_url('/grade/report/transcript/manage_policies.php', [
    'action'   => 'add',
    'schoolid' => $schoolid,
]);
echo html_writer::div(
    $OUTPUT->single_button($addurl, get_string('addcustomsection', 'gradereport_transcript'), 'get'),
    'mb-3'
);

// Get all sections for this school.
$sections = $DB->get_records('gradereport_transcript_policies',
    ['schoolid' => $schoolid], 'sortorder ASC, id ASC');

if (empty($sections)) {
    echo html_writer::div(
        get_string('nosections', 'gradereport_transcript'),
        'alert alert-info'
    );
} else {
    // Display table.
    $table = new html_table();
    $table->head = [
        get_string('sortorder', 'gradereport_transcript'),
        get_string('sectiontitle', 'gradereport_transcript'),
        get_string('sectiontype', 'gradereport_transcript'),
        get_string('actions', 'gradereport_transcript'),
    ];
    $table->attributes['class'] = 'generaltable table table-striped';

    $sectionkeys = array_keys($sections);
    $sectioncount = count($sectionkeys);
    $i = 0;

    foreach ($sections as $section) {
        // Build type label.
        $typekey = 'sectiontype_' . $section->policytype;
        $typelabel = get_string($typekey, 'gradereport_transcript');

        // Build actions.
        $editurl = new moodle_url('/grade/report/transcript/manage_policies.php', [
            'action'   => 'edit',
            'id'       => $section->id,
            'schoolid' => $schoolid,
        ]);
        $deleteurl = new moodle_url('/grade/report/transcript/manage_policies.php', [
            'action'   => 'delete',
            'id'       => $section->id,
            'schoolid' => $schoolid,
            'sesskey'  => sesskey(),
        ]);

        $actions = html_writer::link($editurl, get_string('edit'));
        $actions .= ' | ' . html_writer::link($deleteurl, get_string('delete'));

        // Move Up (not for first item).
        if ($i > 0) {
            $moveupurl = new moodle_url('/grade/report/transcript/manage_policies.php', [
                'action'   => 'moveup',
                'id'       => $section->id,
                'schoolid' => $schoolid,
                'sesskey'  => sesskey(),
            ]);
            $actions .= ' | ' . html_writer::link($moveupurl,
                get_string('moveup', 'gradereport_transcript'));
        }

        // Move Down (not for last item).
        if ($i < $sectioncount - 1) {
            $movedownurl = new moodle_url('/grade/report/transcript/manage_policies.php', [
                'action'   => 'movedown',
                'id'       => $section->id,
                'schoolid' => $schoolid,
                'sesskey'  => sesskey(),
            ]);
            $actions .= ' | ' . html_writer::link($movedownurl,
                get_string('movedown', 'gradereport_transcript'));
        }

        $table->data[] = [
            $section->sortorder,
            s($section->title),
            $typelabel,
            $actions,
        ];

        $i++;
    }

    echo html_writer::table($table);
}

// Reset to Defaults button.
echo html_writer::start_div('mt-3');
echo html_writer::link(
    new moodle_url('/grade/report/transcript/manage_policies.php', [
        'schoolid' => $schoolid,
        'action'   => 'reset',
        'sesskey'  => sesskey(),
    ]),
    get_string('resettodefaults', 'gradereport_transcript'),
    [
        'class'   => 'btn btn-secondary',
        'onclick' => 'return confirm("' . get_string('resetconfirm', 'gradereport_transcript') . '");',
    ]
);
echo html_writer::end_div();

echo $OUTPUT->footer();
