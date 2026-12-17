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
 * Transcript PDF generator class
 *
 * @package   gradereport_transcript
 * @copyright 2025 COR4EDU
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/pdflib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/grade/lib.php');
require_once($CFG->dirroot . '/grade/querylib.php');
// Note: transcript_pdf class is autoloaded from classes/ directory.

/**
 * Transcript generator class
 *
 * Generates academic transcripts and CEU certificates in PDF format.
 * Fetches student grades from Moodle gradebook, calculates GPA, and
 * creates professionally formatted PDF documents.
 *
 * @package   gradereport_transcript
 * @copyright 2025 COR4EDU
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradereport_transcript_generator {

    /** @var int Program ID */
    protected $programid;

    /** @var int User ID */
    protected $userid;

    /** @var stdClass Program record */
    protected $program;

    /** @var stdClass School record */
    protected $school;

    /** @var stdClass User record */
    protected $user;

    /** @var array Course mappings */
    protected $coursemappings;

    /** @var array Student grades */
    protected $grades;

    /** @var gradereport_transcript_grade_calculator Grade calculator instance */
    protected $gradecalculator;

    /** @var string Verification code for official transcripts */
    protected $verificationcode;

    /** @var string|null Temporary path to school logo file */
    protected $logotemppath = null;

    /** @var array|false|null Signature image info (null = not loaded yet, false = none uploaded) */
    protected $signaturetemppath = null;

    /** @var int|null Program start date (Unix timestamp) */
    protected $programstartdate = null;

    /** @var string|null Completion status (graduated or withdrawn) */
    protected $completionstatus = null;

    /** @var int|null Graduation date (Unix timestamp) */
    protected $graduationdate = null;

    /** @var int|null Withdrawn date (Unix timestamp) */
    protected $withdrawndate = null;

    /** @var int|null Issue date for the transcript (Unix timestamp, persisted across regenerations) */
    protected $issuedate = null;

    /**
     * Constructor
     *
     * @param int $programid Program ID
     * @param int $userid User ID
     * @throws moodle_exception If program or user not found
     */
    public function __construct($programid, $userid) {
        global $DB;

        $this->programid = $programid;
        $this->userid = $userid;

        // Load program with dynamic column detection.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('gradereport_transcript_programs');

        $columns = 'id, schoolid, categoryid, name, type, pdftemplate, gradescaleid, timecreated, timemodified';

        if ($dbman->field_exists($table, new xmldb_field('credentialtype'))) {
            $columns .= ', credentialtype';
        }

        if ($dbman->field_exists($table, new xmldb_field('hour1label'))) {
            $columns .= ', hour1label, hour2label, hour3label';
        }

        $this->program = $DB->get_record('gradereport_transcript_programs',
            ['id' => $programid], $columns, MUST_EXIST);

        // Add defensive defaults for hour labels if columns don't exist.
        if (!property_exists($this->program, 'hour1label')) {
            $this->program->hour1label = 'Theory Hours';
            $this->program->hour2label = 'Lab Hours';
            $this->program->hour3label = 'Clinical Hours';
        }

        // Load school.
        $this->school = $DB->get_record('gradereport_transcript_schools',
            ['id' => $this->program->schoolid], '*', MUST_EXIST);

        // Load user.
        $this->user = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);

        // Initialize grade calculator.
        require_once(__DIR__ . '/grade_calculator.php');
        $this->gradecalculator = new gradereport_transcript_grade_calculator();
    }

    /**
     * Format grade display string, optionally including percentage.
     *
     * When the school's showpercentagegrade setting is enabled, grades display
     * as "A+ (100%)" instead of just "A+". Transfer credits and grades without
     * a percentage always show letter-only.
     *
     * @param string|null $gradeletter The letter grade (e.g., "A+", "B(T)")
     * @param float|null $gradepercentage The percentage grade (e.g., 95.5)
     * @return string Formatted grade string
     */
    public function format_grade_display(?string $gradeletter, ?float $gradepercentage): string {
        $display = $gradeletter ?: 'N/A';

        if (!empty($this->school->showpercentagegrade)
            && $gradepercentage !== null
            && $display !== 'N/A') {
            $display .= ' (' . round($gradepercentage) . '%)';
        }

        return $display;
    }

    /**
     * Set program completion dates (for official transcripts)
     *
     * @param int|null $startdate Program start date (Unix timestamp)
     * @param string|null $status Completion status (graduated or withdrawn)
     * @param int|null $graduationdate Graduation date (Unix timestamp)
     * @param int|null $withdrawndate Withdrawn date (Unix timestamp)
     */
    public function set_completion_dates($startdate, $status, $graduationdate, $withdrawndate) {
        $this->programstartdate = $startdate;
        $this->completionstatus = $status;
        $this->graduationdate = $graduationdate;
        $this->withdrawndate = $withdrawndate;
    }

    /**
     * Get student information
     *
     * @return stdClass Student information object
     */
    public function get_student_info() {
        return (object)[
            'fullname' => fullname($this->user),
            'firstname' => $this->user->firstname,
            'lastname' => $this->user->lastname,
            'email' => $this->user->email,
            'userid' => $this->user->id,
            'username' => $this->user->username,
        ];
    }

    /**
     * Get course mappings for this program
     *
     * @return array Course mappings
     */
    protected function get_course_mappings() {
        global $DB;

        if (!isset($this->coursemappings)) {
            // Get course mappings with dynamic column detection.
            $dbman = $DB->get_manager();
            $table = new xmldb_table('gradereport_transcript_courses');

            $columns = 'id, programid, courseid, sortorder, theoryhours, labhours, credits, ceuvalue, timecreated, timemodified';

            if ($dbman->field_exists($table, new xmldb_field('clinicalhours'))) {
                $columns .= ', clinicalhours';
            }

            // v1.0.33: Add category mapping fields if they exist (version 2025110101).
            if ($dbman->field_exists($table, new xmldb_field('mappingtype'))) {
                $columns .= ', mappingtype, categoryid';
            }

            $sql = "SELECT $columns
                      FROM {gradereport_transcript_courses}
                     WHERE programid = ?
                  ORDER BY sortorder ASC, id ASC";

            $mappings = $DB->get_records_sql($sql, [$this->programid]);

            // Add defensive defaults for clinicalhours.
            foreach ($mappings as $mapping) {
                if (!property_exists($mapping, 'clinicalhours')) {
                    $mapping->clinicalhours = 0;
                }
                // v1.0.33: Add defaults for category mapping fields (version 2025110101).
                if (!property_exists($mapping, 'mappingtype')) {
                    $mapping->mappingtype = 'course';
                    $mapping->categoryid = 0;
                }
            }

            $this->coursemappings = $mappings;
        }

        return $this->coursemappings;
    }

    /**
     * Get transfer credits for this student and program
     *
     * Retrieves custom transfer credit entries from the database.
     * Transfer credits are displayed ABOVE institutional courses on transcripts.
     *
     * @return array Array of transfer credit course data
     */
    protected function get_transfer_credits() {
        global $DB;

        $sql = "SELECT *
                  FROM {gradereport_transcript_transfer}
                 WHERE programid = ? AND userid = ?
              ORDER BY sortorder ASC, id ASC";

        $transfers = $DB->get_records_sql($sql, [$this->programid, $this->userid]);

        $coursedata = [];
        foreach ($transfers as $transfer) {
            // Format grade with transfer symbol (e.g., "B(T)").
            $gradeletter = trim($transfer->grade);
            if (!empty($gradeletter) && !empty($transfer->transfersymbol)) {
                $gradeletter .= '(' . trim($transfer->transfersymbol) . ')';
            } else if (empty($gradeletter) && !empty($transfer->transfersymbol)) {
                // If no grade, just show transfer symbol.
                $gradeletter = trim($transfer->transfersymbol);
            }

            $coursedata[] = (object)[
                'mapping' => $transfer,
                'course' => (object)[
                    'shortname' => $transfer->coursecode,
                    'fullname' => $transfer->coursename
                ],
                'gradeletter' => $gradeletter,
                'gradevalue' => null,
                'gradepercentage' => null,
                'sortorder' => $transfer->sortorder,
                'istransfer' => true,
            ];
        }

        return $coursedata;
    }

    /**
     * v1.0.32: Get student grade for a gradebook category
     *
     * Fetches the aggregated grade for a gradebook category using Moodle's grade API.
     * Each category has a corresponding grade_item with itemtype='category' that stores
     * the aggregated grade for all assignments within that category.
     *
     * @param object $mapping Course mapping object with categoryid
     * @param int $userid Student user ID
     * @return object|null Grade data object or null if no grade found
     */
    protected function get_student_grade_from_category($mapping, $userid) {
        global $CFG;

        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->libdir . '/grade/grade_item.php');
        require_once($CFG->libdir . '/grade/grade_grade.php');
        require_once($CFG->libdir . '/grade/grade_category.php');

        // v1.0.33: Check if category has any gradeable content (matches course pattern at line 395).
        // This prevents empty categories from incorrectly aggregating to 100% ("A").
        // FIX v2025110116: Check for actual activities (itemtype='mod'), not just category totals.
        global $DB;
        $count = $DB->count_records_select('grade_items',
            'categoryid = :catid AND itemtype = :type',
            ['catid' => $mapping->categoryid, 'type' => 'mod']
        );

        if ($count == 0) {
            return null; // No actual gradeable activities in this category - return null to display as "N/A".
        }

        // v1.0.49: The grade item is looked up in the course the category belongs to, read from the
        // category itself, never from the mapping's stored courseid. Mappings saved before v1.0.49 could
        // store a different course than the category's (the add form's course list and category list
        // were independent), and then every grade printed "N/A".
        $category = $DB->get_record('grade_categories', ['id' => $mapping->categoryid], 'id, courseid');
        if (!$category) {
            return null; // Category no longer exists.
        }
        $categorycourseid = (int)$category->courseid;

        // Fetch the category's grade item.
        $gradeitem = \grade_item::fetch([
            'itemtype' => 'category',
            'iteminstance' => $mapping->categoryid,
            'courseid' => $categorycourseid
        ]);

        if (!$gradeitem) {
            return null; // Category grade item not found.
        }

        // Check if grade needs recalculation.
        if ($gradeitem->needsupdate) {
            grade_regrade_final_grades($categorycourseid);
            // Re-fetch after recalculation.
            $gradeitem = \grade_item::fetch([
                'itemtype' => 'category',
                'iteminstance' => $mapping->categoryid,
                'courseid' => $categorycourseid
            ]);
        }

        // Fetch student's grade for this category.
        $gradegrade = grade_grade::fetch([
            'itemid' => $gradeitem->id,
            'userid' => $userid
        ]);

        if (!$gradegrade || $gradegrade->finalgrade === null) {
            return null; // No grade found for this student.
        }

        $gradevalue = $gradegrade->finalgrade;
        list($gradeletter, $gradepercentage) = $this->format_aggregate_grade($gradeitem, $gradegrade, $gradevalue);

        return (object)[
            'gradevalue' => $gradevalue,
            'gradeletter' => $gradeletter,
            'gradepercentage' => $gradepercentage,
        ];
    }

    /**
     * v1.0.50: Letter and percentage of a category or course total, out of the student's own range.
     *
     * For an aggregate item (category total, course total) Moodle stores each student's own min and max on
     * the grade_grade (rawgrademin/rawgrademax): with Natural aggregation and "Exclude empty grades", items the
     * student has no grade in are left out of that student's maximum. Moodle's own user report formats such a
     * grade against grade_grade::get_grade_min()/get_grade_max() (grade/report/user/classes/report/user.php),
     * not against the grade item's full range. Before v1.0.50 the transcript used the item's full range, so a
     * student with ungraded items got a lower percentage and letter than the gradebook shows.
     *
     * @param \grade_item $gradeitem The aggregate grade item
     * @param \grade_grade $gradegrade The student's grade for it
     * @param float $gradevalue The student's final grade
     * @return array [letter, percentage or null]
     */
    protected function format_aggregate_grade(\grade_item $gradeitem, \grade_grade $gradegrade, float $gradevalue): array {
        $grademin = (float)$gradegrade->get_grade_min();
        $grademax = (float)$gradegrade->get_grade_max();

        // Format against a copy of the item carrying the student's range, as the user report does.
        $displayitem = clone $gradeitem;
        $displayitem->grademin = $grademin;
        $displayitem->grademax = $grademax;

        $gradeletter = grade_format_gradevalue($gradevalue, $displayitem, true, GRADE_DISPLAY_TYPE_LETTER);

        $gradepercentage = null;
        if ($grademax > $grademin) {
            $gradepercentage = (($gradevalue - $grademin) / ($grademax - $grademin)) * 100;
        }

        return [$gradeletter, $gradepercentage];
    }

    /**
     * Get student grades for all mapped courses
     *
     * Uses Moodle's official Gradebook API (grade_get_course_grade) to retrieve
     * final course grades. This method handles grade overrides, hidden grades,
     * locked grades, and automatically recalculates stale grades.
     *
     * Now includes transfer credits FIRST, followed by institutional courses.
     * AACRAO v1.0.17: Excludes institutional courses replaced by transfer credits.
     * v1.0.32: Supports both course-level and category-level grade fetching.
     *
     * @return array Array of course data with grades (transfer + institutional)
     */
    public function get_student_grades() {
        global $DB, $CFG;

        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->dirroot . '/grade/querylib.php'); // For grade_get_gradable_activities().

        if (!isset($this->grades)) {
            // Get transfer credits FIRST.
            $transfercredits = $this->get_transfer_credits();

            // Build list of institutional courses replaced by transfer credits (AACRAO compliance).
            $replacedcourses = [];
            $equivalencies = $DB->get_records('gradereport_transcript_equivalency',
                ['programid' => $this->programid, 'userid' => $this->userid], '', 'courseid, transferid');
            foreach ($equivalencies as $equiv) {
                $replacedcourses[$equiv->courseid] = true;
            }

            // Get institutional courses.
            $mappings = $this->get_course_mappings();
            $coursedata = [];

            foreach ($mappings as $mapping) {
                $course = $DB->get_record('course', ['id' => $mapping->courseid], '*', IGNORE_MISSING);

                if (!$course) {
                    continue; // Skip if course doesn't exist.
                }

                // AACRAO compliance: Skip courses replaced by transfer credits.
                if (isset($replacedcourses[$course->id])) {
                    continue; // This course is replaced by a transfer credit - don't show duplicate.
                }

                $gradevalue = null;
                $gradeletter = null;
                $gradepercentage = null;

                // v1.0.32: Check mapping type and feature flag.
                $categorymapping_enabled = get_config('gradereport_transcript', 'enablecategorymapping');
                $mappingtype = $mapping->mappingtype ?? 'course'; // Default to 'course' for backward compatibility.

                if ($categorymapping_enabled && $mappingtype === 'category' && !empty($mapping->categoryid)) {
                    // NEW: Fetch grade from gradebook category.
                    $gradedata = $this->get_student_grade_from_category($mapping, $this->userid);

                    if ($gradedata) {
                        $gradevalue = $gradedata->gradevalue;
                        $gradeletter = $gradedata->gradeletter;
                        $gradepercentage = $gradedata->gradepercentage;
                    }
                    // If null, grade will display as "N/A" (no grade in category yet).

                } else {
                    // EXISTING: Fetch grade from course (default behavior).
                    // Check if course has gradeable activities BEFORE fetching grade.
                    // This prevents empty courses from incorrectly aggregating to 100% ("A").
                    // Per Moodle best practices: only show grades for courses with actual gradeable content.
                    $gradable_activities = grade_get_gradable_activities($course->id);

                    if (!empty($gradable_activities)) {
                        // Course has gradeable content - proceed with grade fetching.

                        // Check if grade needs recalculation before fetching.
                        $gradeitem = grade_item::fetch([
                            'courseid' => $course->id,
                            'itemtype' => 'course'
                        ]);

                        if ($gradeitem && $gradeitem->needsupdate) {
                            // Force recalculation to ensure fresh, accurate grades.
                            // This is critical for transcripts to show current grades.
                            grade_regrade_final_grades($course->id);
                        }

                        // Use Moodle's official API to get course grade.
                        // This handles all gradebook logic: overrides, hidden grades, aggregation, etc.
                        $coursegrade = grade_get_course_grade($this->userid, $course->id);

                        if ($coursegrade && isset($coursegrade->grade) && $coursegrade->grade !== null) {
                            $gradevalue = $coursegrade->grade;

                            // Re-fetch grade item for letter formatting (after potential recalculation).
                            $gradeitem = grade_item::fetch([
                                'courseid' => $course->id,
                                'itemtype' => 'course'
                            ]);

                            if ($gradeitem) {
                                // v1.0.50: letter and percentage out of the student's own range (the course
                                // total is an aggregate item, see format_aggregate_grade()).
                                $coursegradegrade = \grade_grade::fetch([
                                    'itemid' => $gradeitem->id,
                                    'userid' => $this->userid,
                                ]);
                                if ($coursegradegrade) {
                                    list($gradeletter, $gradepercentage) =
                                        $this->format_aggregate_grade($gradeitem, $coursegradegrade, (float)$gradevalue);
                                } else {
                                    $gradeletter = grade_format_gradevalue(
                                        $gradevalue,
                                        $gradeitem,
                                        true,
                                        GRADE_DISPLAY_TYPE_LETTER
                                    );
                                    if ($gradeitem->grademax > $gradeitem->grademin) {
                                        $gradepercentage = (($gradevalue - $gradeitem->grademin) /
                                                           ($gradeitem->grademax - $gradeitem->grademin)) * 100;
                                    }
                                }
                            }
                        }
                    }
                    // If no gradeable activities, leave gradevalue/gradeletter/gradepercentage as NULL (displays as "N/A").
                }

                $coursedata[] = (object)[
                    'mapping' => $mapping,
                    'course' => $course,
                    'gradevalue' => $gradevalue,
                    'gradeletter' => $gradeletter,
                    'gradepercentage' => $gradepercentage,
                    'sortorder' => $mapping->sortorder,
                    'istransfer' => false,
                ];
            }

            // Merge transfer credits FIRST, then institutional courses.
            $this->grades = array_merge($transfercredits, $coursedata);
        }

        return $this->grades;
    }

    /**
     * Generate PDF transcript
     *
     * @param string $outputmode Output mode: 'D' for download, 'I' for inline, 'S' for string
     * @param bool $official Whether this is an official transcript
     * @return mixed PDF output or string
     */
    public function generate_pdf($outputmode = 'D', $official = false) {
        // Create custom PDF instance with header/footer support (v1.0.21).
        $pdf = new gradereport_transcript_pdf('P', 'mm', 'A4', true, 'UTF-8', false);

        // Set PDF properties for header/footer.
        $pdf->school = $this->school;
        $pdf->official = $official;
        $pdf->generator = $this;

        // Set document information.
        $pdf->SetCreator('Moodle - Academic Transcripts Plugin');
        $pdf->SetAuthor($this->school->name);
        $pdf->SetTitle('Academic Transcript - ' . fullname($this->user));

        // Set margins (v1.0.21: 30mm top for header, 20mm bottom for footer+page numbers).
        $pdf->SetMargins(15, 30, 15);
        $pdf->SetAutoPageBreak(true, 20);

        // Enable header and footer printing.
        $pdf->setPrintHeader(true);
        $pdf->setPrintFooter(true);

        // Add page.
        $pdf->AddPage();

        // Generate content based on program type.
        switch ($this->program->type) {
            case 'hourbased':
                $this->generate_hourbased_content($pdf, $official);
                break;
            case 'creditbased':
                $this->generate_creditbased_content($pdf, $official);
                break;
            case 'ceu':
                $this->generate_ceu_content($pdf, $official);
                break;
            default:
                throw new moodle_exception('invalidprogramtype', 'gradereport_transcript', '', $this->program->type);
        }

        // Generate filename.
        $filename = $this->generate_filename($official);

        // Output PDF.
        return $pdf->Output($filename, $outputmode);
    }

    /**
     * Generate hour-based transcript content
     *
     * @param pdf $pdf PDF object
     * @param bool $official Whether this is official
     */
    protected function generate_hourbased_content($pdf, $official) {
        // Header section.
        $this->add_header($pdf, $official);

        // Student information section.
        $this->add_student_info($pdf);

        // Program information.
        $this->add_program_info($pdf);

        // Course table with hours.
        $this->add_hourbased_courses_table($pdf, $official);

        // Footer with verification.
        $this->add_footer($pdf, $official);

        // Academic information page (page 2) - only for official transcripts.
        if ($official) {
            $this->add_academic_info_page($pdf);
        }
    }

    /**
     * Generate credit-based transcript content
     *
     * @param pdf $pdf PDF object
     * @param bool $official Whether this is official
     */
    protected function generate_creditbased_content($pdf, $official) {
        // Header section.
        $this->add_header($pdf, $official);

        // Student information section.
        $this->add_student_info($pdf);

        // Program information.
        $this->add_program_info($pdf);

        // Course table with credits and GPA.
        $this->add_creditbased_courses_table($pdf, $official);

        // Footer with verification.
        $this->add_footer($pdf, $official);

        // Academic information page (page 2) - only for official transcripts.
        if ($official) {
            $this->add_academic_info_page($pdf);
        }
    }

    /**
     * Generate CEU certificate content
     *
     * @param pdf $pdf PDF object
     * @param bool $official Whether this is official
     */
    protected function generate_ceu_content($pdf, $official) {
        // Header section.
        $this->add_header($pdf, $official);

        // Student information section.
        $this->add_student_info($pdf);

        // Program information.
        $this->add_program_info($pdf);

        // CEU courses table.
        $this->add_ceu_courses_table($pdf);

        // Footer with verification.
        $this->add_footer($pdf, $official);

        // Academic information page (page 2) - only for official transcripts.
        if ($official) {
            $this->add_academic_info_page($pdf);
        }
    }

    /**
     * Add header section to PDF (v1.0.20: now handled by callback)
     *
     * @param pdf $pdf PDF object
     * @param bool $official Whether this is official
     */
    protected function add_header($pdf, $official) {
        // v1.0.20: Header is now added to all pages via callback.
        // This method only adds spacing on page 1.
        $pdf->Ln(2);
    }

    /**
     * Add student information section
     *
     * @param pdf $pdf PDF object
     */
    protected function add_student_info($pdf) {
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->Cell(0, 7, 'STUDENT INFORMATION', 0, 1, 'L');

        // Row 1: Name (full width).
        $pdf->SetFont('helvetica', '', 10);
        $pdf->Cell(55, 6, 'Name:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 6, fullname($this->user), 0, 1, 'L');

        // Row 2: Email (full width).
        $pdf->SetFont('helvetica', '', 10);
        $pdf->Cell(55, 6, 'Email:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 6, $this->user->email, 0, 1, 'L');

        // Row 3: Student Status (full width).
        $pdf->SetFont('helvetica', '', 10);
        $pdf->Cell(55, 6, 'Student Status:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 10);
        if ($this->completionstatus === 'graduated') {
            $statustext = 'Graduate';
        } else if ($this->completionstatus === 'withdrawn') {
            $statustext = 'Withdrawn';
        } else {
            $statustext = 'Active';
        }
        $pdf->Cell(0, 6, $statustext, 0, 1, 'L');

        // Row 4: Start Date (full width, only if set).
        if ($this->programstartdate !== null) {
            $pdf->SetFont('helvetica', '', 10);
            $pdf->Cell(55, 6, 'Start Date:', 0, 0, 'L');
            $pdf->SetFont('helvetica', 'B', 10);
            $pdf->Cell(0, 6, date('m/d/Y', $this->programstartdate), 0, 1, 'L');
        }

        // Row 5: Graduation Date, Last Day of Attendance, or N/A (full width).
        if ($this->completionstatus === 'graduated' && $this->graduationdate !== null) {
            $pdf->SetFont('helvetica', '', 10);
            $pdf->Cell(55, 6, 'Graduation Date:', 0, 0, 'L');
            $pdf->SetFont('helvetica', 'B', 10);
            $pdf->Cell(0, 6, date('m/d/Y', $this->graduationdate), 0, 1, 'L');
        } else if ($this->completionstatus === 'withdrawn' && $this->withdrawndate !== null) {
            $pdf->SetFont('helvetica', '', 10);
            $pdf->Cell(55, 6, 'Last Day of Attendance:', 0, 0, 'L');
            $pdf->SetFont('helvetica', 'B', 10);
            $pdf->Cell(0, 6, date('m/d/Y', $this->withdrawndate), 0, 1, 'L');
        } else {
            $pdf->SetFont('helvetica', '', 10);
            $pdf->Cell(55, 6, 'Graduation Date:', 0, 0, 'L');
            $pdf->SetFont('helvetica', 'B', 10);
            $pdf->Cell(0, 6, 'N/A', 0, 1, 'L');
        }

        $pdf->Ln(5);
    }

    /**
     * Add program information section
     *
     * @param pdf $pdf PDF object
     */
    protected function add_program_info($pdf) {
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->Cell(0, 7, 'PROGRAM INFORMATION', 0, 1, 'L');

        // Row 1: Program name.
        $pdf->SetFont('helvetica', '', 10);
        $pdf->Cell(55, 6, 'Program:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 6, $this->program->name, 0, 1, 'L');

        // Row 2: Credential Type (if set).
        if (!empty($this->program->credentialtype)) {
            $pdf->SetFont('helvetica', '', 10);
            $pdf->Cell(55, 6, 'Credential Type:', 0, 0, 'L');
            $pdf->SetFont('helvetica', 'B', 10);
            $label = get_string('credentialtype_' . $this->program->credentialtype, 'gradereport_transcript');
            $pdf->Cell(0, 6, $label, 0, 1, 'L');
        }

        $pdf->Ln(5);
    }

    /**
     * Add transfer credits section (v1.0.19)
     *
     * Displays transfer credits in a separate section before institutional courses,
     * grouped by originating institution. Follows industry standards (UC system, major universities).
     *
     * @param pdf $pdf PDF object
     * @param array $transfercredits Array of transfer credit course data
     * @return array Transfer credit totals [hour1, hour2, hour3, total]
     */
    protected function add_transfer_credits_section($pdf, $transfercredits) {
        if (empty($transfercredits)) {
            return ['hour1' => 0, 'hour2' => 0, 'hour3' => 0, 'total' => 0]; // No transfer credits to display.
        }

        global $DB;

        // Section header.
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 7, get_string('transfercredits', 'gradereport_transcript'), 0, 1, 'L');
        $pdf->Ln(2);

        // Group transfer credits by institution.
        $byinstitution = [];
        foreach ($transfercredits as $credit) {
            $institution = $credit->mapping->institution ?? 'Unknown Institution';
            if (!isset($byinstitution[$institution])) {
                $byinstitution[$institution] = [];
            }
            $byinstitution[$institution][] = $credit;
        }

        // Determine which hour columns to show.
        $showhour1 = !empty(trim($this->program->hour1label));
        $showhour2 = !empty(trim($this->program->hour2label));
        $showhour3 = !empty(trim($this->program->hour3label));

        // Track totals across ALL institutions for transfer credits.
        $totaltransferhour1 = 0;
        $totaltransferhour2 = 0;
        $totaltransferhour3 = 0;
        $totaltransfer = 0;

        // Display each institution's credits.
        foreach ($byinstitution as $institution => $credits) {
            // Institution name.
            $pdf->SetFont('helvetica', 'B', 9);
            $pdf->Cell(20, 5, get_string('transfercreditsfrom', 'gradereport_transcript'), 0, 0, 'L');
            $pdf->SetFont('helvetica', '', 9);
            $pdf->Cell(0, 5, $institution, 0, 1, 'L');
            $pdf->Ln(1);

            // Build HTML table.
            $html = '<table border="1" cellpadding="4" cellspacing="0" style="font-size:9pt;">';

            // Header row.
            $html .= '<tr style="background-color:#CCCCCC;font-weight:bold;">';
            $html .= '<th width="45%" align="left">Course</th>';
            $html .= '<th width="10%" align="center">Grade</th>';

            if ($showhour1) {
                $html .= '<th width="12%" align="center">' . htmlspecialchars($this->program->hour1label) . '</th>';
            }
            if ($showhour2) {
                $html .= '<th width="12%" align="center">' . htmlspecialchars($this->program->hour2label) . '</th>';
            }
            if ($showhour3) {
                $html .= '<th width="12%" align="center">' . htmlspecialchars($this->program->hour3label) . '</th>';
            }

            $html .= '<th width="15%" align="center">Total Hours</th>';
            $html .= '</tr>';

            // Data rows.
            $totalhour1 = 0;
            $totalhour2 = 0;
            $totalhour3 = 0;
            $grandtotal = 0;

            foreach ($credits as $coursedata) {
                $mapping = $coursedata->mapping;
                $course = $coursedata->course;

                // Transfer credit: check if detailed hour breakdown is available.
                $hour1 = $mapping->theoryhours ?? 0.0;
                $hour2 = $mapping->labhours ?? 0.0;
                $hour3 = $mapping->clinicalhours ?? 0.0;

                // If detailed breakdown exists, use it. Otherwise use single hours field.
                if ($hour1 > 0 || $hour2 > 0 || $hour3 > 0) {
                    $rowtotal = $hour1 + $hour2 + $hour3;
                } else {
                    // Legacy: single hours field only.
                    $rowtotal = $mapping->hours ?? 0.0;
                    $hour1 = 0.0;
                    $hour2 = 0.0;
                    $hour3 = 0.0;
                }

                $coursename = htmlspecialchars($course->shortname . ' - ' . $course->fullname);

                $html .= '<tr>';
                $html .= '<td align="left">' . $coursename . '</td>';
                $html .= '<td align="center">' . htmlspecialchars($this->format_grade_display($coursedata->gradeletter, $coursedata->gradepercentage)) . '</td>';

                if ($showhour1) {
                    $html .= '<td align="center">' . number_format($hour1, 1) . '</td>';
                    $totalhour1 += $hour1;
                }
                if ($showhour2) {
                    $html .= '<td align="center">' . number_format($hour2, 1) . '</td>';
                    $totalhour2 += $hour2;
                }
                if ($showhour3) {
                    $html .= '<td align="center">' . number_format($hour3, 1) . '</td>';
                    $totalhour3 += $hour3;
                }

                $html .= '<td align="center">' . number_format($rowtotal, 1) . '</td>';
                $html .= '</tr>';

                $grandtotal += $rowtotal;
            }

            // Add this institution's totals to the overall transfer totals.
            $totaltransferhour1 += $totalhour1;
            $totaltransferhour2 += $totalhour2;
            $totaltransferhour3 += $totalhour3;
            $totaltransfer += $grandtotal;

            // Totals row for this institution.
            $html .= '<tr style="font-weight:bold;">';
            $html .= '<td align="right">' . get_string('totaltransfercredits', 'gradereport_transcript') . '</td>';
            $html .= '<td align="center"></td>';

            if ($showhour1) {
                $html .= '<td align="center">' . number_format($totalhour1, 1) . '</td>';
            }
            if ($showhour2) {
                $html .= '<td align="center">' . number_format($totalhour2, 1) . '</td>';
            }
            if ($showhour3) {
                $html .= '<td align="center">' . number_format($totalhour3, 1) . '</td>';
            }

            $html .= '<td align="center">' . number_format($grandtotal, 1) . '</td>';
            $html .= '</tr>';
            $html .= '</table>';

            // Write HTML table.
            $pdf->writeHTML($html, true, false, true, false, '');

            $pdf->Ln(5);
        }

        // Return transfer credit totals for use in grand total calculation.
        return [
            'hour1' => $totaltransferhour1,
            'hour2' => $totaltransferhour2,
            'hour3' => $totaltransferhour3,
            'total' => $totaltransfer
        ];
    }

    /**
     * Add hour-based courses table
     *
     * @param pdf $pdf PDF object
     * @param bool $official Whether this is official transcript
     */
    protected function add_hourbased_courses_table($pdf, $official = false) {
        global $DB; // v1.0.33: Required for category name lookup in foreach loop below.

        // Add disclaimer for unofficial transcripts at top.
        if (!$official) {
            $pdf->SetFont('helvetica', 'BI', 10);
            $pdf->SetTextColor(204, 0, 0);  // Red color.
            $pdf->Cell(0, 7, get_string('unofficialdisclaimer', 'gradereport_transcript'), 0, 1, 'C');
            $pdf->SetTextColor(0, 0, 0);  // Reset to black.
            $pdf->Ln(3);
        }

        $grades = $this->get_student_grades();

        // Separate transfer credits from institutional courses (v1.0.19).
        $transfercredits = [];
        $institutionalcourses = [];

        foreach ($grades as $coursedata) {
            if (isset($coursedata->istransfer) && $coursedata->istransfer === true) {
                $transfercredits[] = $coursedata;
            } else {
                $institutionalcourses[] = $coursedata;
            }
        }

        // Display transfer credits section first (if any) and capture totals.
        $transfertotals = $this->add_transfer_credits_section($pdf, $transfercredits);

        // Table header for institutional courses.
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 7, get_string('institutionalcoursesandhours', 'gradereport_transcript'), 0, 1, 'L');

        // Determine which hour columns to show.
        $showhour1 = !empty(trim($this->program->hour1label));
        $showhour2 = !empty(trim($this->program->hour2label));
        $showhour3 = !empty(trim($this->program->hour3label));

        // Build HTML table for better text wrapping.
        $html = '<table border="1" cellpadding="4" cellspacing="0" style="font-size:9pt;">';

        // Header row.
        $html .= '<tr style="background-color:#CCCCCC;font-weight:bold;">';
        $html .= '<th width="45%" align="left">Course</th>';
        $html .= '<th width="10%" align="center">Grade</th>';

        if ($showhour1) {
            $html .= '<th width="12%" align="center">' . htmlspecialchars($this->program->hour1label) . '</th>';
        }
        if ($showhour2) {
            $html .= '<th width="12%" align="center">' . htmlspecialchars($this->program->hour2label) . '</th>';
        }
        if ($showhour3) {
            $html .= '<th width="12%" align="center">' . htmlspecialchars($this->program->hour3label) . '</th>';
        }

        $html .= '<th width="15%" align="center">Total Hours</th>';
        $html .= '</tr>';

        // Data rows (institutional courses only - transfer credits shown in separate section).
        $totalhour1 = 0;
        $totalhour2 = 0;
        $totalhour3 = 0;
        $grandtotal = 0;

        foreach ($institutionalcourses as $coursedata) {
            $mapping = $coursedata->mapping;
            $course = $coursedata->course;

            // Institutional course: use detailed hour breakdown.
            $hour1 = $mapping->theoryhours ?? 0.0;
            $hour2 = $mapping->labhours ?? 0.0;
            $hour3 = $mapping->clinicalhours ?? 0.0;
            $rowtotal = $hour1 + $hour2 + $hour3;

            // v1.0.33: Use category fullname for category mappings, course name for course mappings.
            $categorymapping_enabled = get_config('gradereport_transcript', 'enablecategorymapping');
            if ($categorymapping_enabled &&
                isset($mapping->mappingtype) &&
                $mapping->mappingtype === 'category' &&
                !empty($mapping->categoryid)) {
                // Fetch category fullname.
                $category = $DB->get_record('grade_categories',
                    ['id' => $mapping->categoryid], 'id, fullname');
                if ($category) {
                    $coursename = htmlspecialchars($category->fullname);
                } else {
                    $coursename = htmlspecialchars($course->shortname . ' - ' . $course->fullname);
                }
            } else {
                $coursename = htmlspecialchars($course->shortname . ' - ' . $course->fullname);
            }

            $html .= '<tr>';
            $html .= '<td align="left">' . $coursename . '</td>';
            $html .= '<td align="center">' . htmlspecialchars($this->format_grade_display($coursedata->gradeletter, $coursedata->gradepercentage)) . '</td>';

            if ($showhour1) {
                $html .= '<td align="center">' . number_format($hour1, 1) . '</td>';
                $totalhour1 += $hour1;
            }
            if ($showhour2) {
                $html .= '<td align="center">' . number_format($hour2, 1) . '</td>';
                $totalhour2 += $hour2;
            }
            if ($showhour3) {
                $html .= '<td align="center">' . number_format($hour3, 1) . '</td>';
                $totalhour3 += $hour3;
            }

            $html .= '<td align="center">' . number_format($rowtotal, 1) . '</td>';
            $html .= '</tr>';

            $grandtotal += $rowtotal;
        }

        // Totals row (institutional courses only).
        $html .= '<tr style="font-weight:bold;">';
        $html .= '<td align="right">TOTAL</td>';
        $html .= '<td align="center"></td>';

        if ($showhour1) {
            $html .= '<td align="center">' . number_format($totalhour1, 1) . '</td>';
        }
        if ($showhour2) {
            $html .= '<td align="center">' . number_format($totalhour2, 1) . '</td>';
        }
        if ($showhour3) {
            $html .= '<td align="center">' . number_format($totalhour3, 1) . '</td>';
        }

        $html .= '<td align="center">' . number_format($grandtotal, 1) . '</td>';
        $html .= '</tr>';

        // Add GRAND TOTAL row if transfer credits exist (v1.0.24).
        if ($transfertotals['total'] > 0) {
            $html .= '<tr style="font-weight:bold;background-color:#EEEEEE;">';
            $html .= '<td align="right">GRAND TOTAL (Including Transfer Credits)</td>';
            $html .= '<td align="center"></td>';

            if ($showhour1) {
                $html .= '<td align="center">' . number_format($totalhour1 + $transfertotals['hour1'], 1) . '</td>';
            }
            if ($showhour2) {
                $html .= '<td align="center">' . number_format($totalhour2 + $transfertotals['hour2'], 1) . '</td>';
            }
            if ($showhour3) {
                $html .= '<td align="center">' . number_format($totalhour3 + $transfertotals['hour3'], 1) . '</td>';
            }

            $html .= '<td align="center">' . number_format($grandtotal + $transfertotals['total'], 1) . '</td>';
            $html .= '</tr>';
        }

        $html .= '</table>';

        // Write HTML table.
        $pdf->writeHTML($html, true, false, true, false, '');

        $pdf->Ln(3);

        // Calculate GPA (using school's custom scale).
        $gpa = $this->gradecalculator->calculate_weighted_gpa($grades, 'hours', $this->school->id);

        // GPA row.
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(90, 6, 'CUMULATIVE GPA:', 0, 0, 'R');
        $pdf->Cell(20, 6, number_format($gpa, 2), 0, 1, 'L');

        $pdf->Ln(5);
    }

    /**
     * Add credit-based courses table
     *
     * @param pdf $pdf PDF object
     * @param bool $official Whether this is official transcript
     */
    protected function add_creditbased_courses_table($pdf, $official = false) {
        // Add disclaimer for unofficial transcripts at top.
        if (!$official) {
            $pdf->SetFont('helvetica', 'BI', 10);
            $pdf->SetTextColor(204, 0, 0);  // Red color.
            $pdf->Cell(0, 7, get_string('unofficialdisclaimer', 'gradereport_transcript'), 0, 1, 'C');
            $pdf->SetTextColor(0, 0, 0);  // Reset to black.
            $pdf->Ln(3);
        }

        $grades = $this->get_student_grades();

        // Separate transfer credits from institutional courses.
        $transfercredits = [];
        $institutionalcredits = [];
        foreach ($grades as $coursedata) {
            if (!empty($coursedata->istransfer)) {
                $transfercredits[] = $coursedata;
            } else {
                $institutionalcredits[] = $coursedata;
            }
        }

        // Calculate GPA (using school's custom scale).
        $gpa = $this->gradecalculator->calculate_weighted_gpa($grades, 'credits', $this->school->id);

        // Table header.
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 7, 'COURSES AND GRADES', 0, 1, 'L');

        // Build HTML table for better text wrapping.
        $html = '<table border="1" cellpadding="4" cellspacing="0" style="font-size:9pt;">';

        // Header row.
        $html .= '<tr style="background-color:#CCCCCC;font-weight:bold;">';
        $html .= '<th width="60%" align="left">Course</th>';
        $html .= '<th width="13%" align="center">Grade</th>';
        $html .= '<th width="13%" align="center">Credits</th>';
        $html .= '<th width="14%" align="center">Points</th>';
        $html .= '</tr>';

        // Transfer credits section.
        $transfertotalcredits = 0;
        $transfertotalpoints = 0;

        if (!empty($transfercredits)) {
            // Group transfer credits by institution.
            $byinstitution = [];
            foreach ($transfercredits as $coursedata) {
                $institution = $coursedata->mapping->institution ?? 'Unknown Institution';
                if (!isset($byinstitution[$institution])) {
                    $byinstitution[$institution] = [];
                }
                $byinstitution[$institution][] = $coursedata;
            }

            // Display each institution's credits separately.
            foreach ($byinstitution as $institution => $institutioncredits) {
                // Institution section header.
                $html .= '<tr style="background-color:#EEEEEE;font-weight:bold;">';
                $html .= '<td colspan="4" align="left">TRANSFER CREDITS FROM: ' . htmlspecialchars(strtoupper($institution)) . '</td>';
                $html .= '</tr>';

                $institutiontotalcredits = 0;

                foreach ($institutioncredits as $coursedata) {
                    $mapping = $coursedata->mapping;
                    $course = $coursedata->course;

                    // AACRAO Standard: Transfer credits do not generate quality points for institutional GPA.
                    $coursename = htmlspecialchars($course->shortname . ' - ' . $course->fullname);

                    $html .= '<tr>';
                    $html .= '<td align="left">' . $coursename . '</td>';
                    $html .= '<td align="center">' . htmlspecialchars($this->format_grade_display($coursedata->gradeletter, $coursedata->gradepercentage)) . '</td>';
                    $html .= '<td align="center">' . number_format($mapping->credits, 1) . '</td>';
                    $html .= '<td align="center">N/A</td>';
                    $html .= '</tr>';

                    $institutiontotalcredits += $mapping->credits;
                    // Do not add to $transfertotalpoints - transfer credits excluded from quality points.
                }

                // Subtotal for this institution.
                $html .= '<tr style="font-weight:bold;background-color:#F5F5F5;">';
                $html .= '<td align="right">' . htmlspecialchars($institution) . ' Subtotal</td>';
                $html .= '<td align="center"></td>';
                $html .= '<td align="center">' . number_format($institutiontotalcredits, 1) . '</td>';
                $html .= '<td align="center">N/A</td>';
                $html .= '</tr>';

                $transfertotalcredits += $institutiontotalcredits;
            }

            // Grand total for all transfer credits (if multiple institutions).
            if (count($byinstitution) > 1) {
                $html .= '<tr style="font-weight:bold;background-color:#DDDDDD;">';
                $html .= '<td align="right">All Transfer Credits Total</td>';
                $html .= '<td align="center"></td>';
                $html .= '<td align="center">' . number_format($transfertotalcredits, 1) . '</td>';
                $html .= '<td align="center">N/A</td>';
                $html .= '</tr>';
            }
        }

        // Institutional credits section.
        $institutionaltotalcredits = 0;
        $institutionaltotalpoints = 0;

        if (!empty($institutionalcredits)) {
            // Institutional credits section header.
            $html .= '<tr style="background-color:#EEEEEE;font-weight:bold;">';
            $html .= '<td colspan="4" align="left">INSTITUTIONAL CREDITS</td>';
            $html .= '</tr>';

            foreach ($institutionalcredits as $coursedata) {
                $mapping = $coursedata->mapping;
                $course = $coursedata->course;

                $gradepoints = $this->gradecalculator->letter_to_gpa($coursedata->gradeletter ?? '', $this->school->id);
                if ($gradepoints === null) {
                    // Excluded grade (W, I, WF, N/A, etc.) — no quality points.
                    $qualitypoints = null;
                    $qpdisplay = 'N/A';
                } else {
                    $qualitypoints = $gradepoints * $mapping->credits;
                    $qpdisplay = number_format($qualitypoints, 2);
                }

                $coursename = htmlspecialchars($course->shortname . ' - ' . $course->fullname);

                $html .= '<tr>';
                $html .= '<td align="left">' . $coursename . '</td>';
                $html .= '<td align="center">' . htmlspecialchars($this->format_grade_display($coursedata->gradeletter, $coursedata->gradepercentage)) . '</td>';
                $html .= '<td align="center">' . number_format($mapping->credits, 1) . '</td>';
                $html .= '<td align="center">' . $qpdisplay . '</td>';
                $html .= '</tr>';

                $institutionaltotalcredits += $mapping->credits;
                if ($qualitypoints !== null) {
                    $institutionaltotalpoints += $qualitypoints;
                }
            }

            // Institutional credits subtotal.
            $html .= '<tr style="font-weight:bold;background-color:#F5F5F5;">';
            $html .= '<td align="right">Institutional Credits Subtotal</td>';
            $html .= '<td align="center"></td>';
            $html .= '<td align="center">' . number_format($institutionaltotalcredits, 1) . '</td>';
            $html .= '<td align="center">' . number_format($institutionaltotalpoints, 2) . '</td>';
            $html .= '</tr>';
        }

        // Grand totals row.
        $totalcredits = $transfertotalcredits + $institutionaltotalcredits;
        // AACRAO Standard: Only institutional quality points count toward GPA.
        $totalpoints = $institutionaltotalpoints;

        $html .= '<tr style="font-weight:bold;background-color:#CCCCCC;">';
        $html .= '<td align="right">TOTAL CREDITS</td>';
        $html .= '<td align="center"></td>';
        $html .= '<td align="center">' . number_format($totalcredits, 1) . '</td>';
        $html .= '<td align="center">' . number_format($totalpoints, 2) . '</td>';
        $html .= '</tr>';
        $html .= '</table>';

        // Write HTML table.
        $pdf->writeHTML($html, true, false, true, false, '');

        $pdf->Ln(3);

        // GPA row.
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(90, 6, 'CUMULATIVE GPA:', 0, 0, 'R');
        $pdf->Cell(20, 6, number_format($gpa, 2), 0, 1, 'L');

        $pdf->Ln(5);
    }

    /**
     * Add CEU courses table
     *
     * @param pdf $pdf PDF object
     */
    protected function add_ceu_courses_table($pdf) {
        $grades = $this->get_student_grades();

        // Table header.
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 7, 'CONTINUING EDUCATION UNITS', 0, 1, 'L');

        // Build HTML table for better text wrapping.
        $html = '<table border="1" cellpadding="4" cellspacing="0" style="font-size:9pt;">';

        // Header row.
        $html .= '<tr style="background-color:#CCCCCC;font-weight:bold;">';
        $html .= '<th width="73%" align="left">Course</th>';
        $html .= '<th width="13%" align="center">Grade</th>';
        $html .= '<th width="14%" align="center">CEUs</th>';
        $html .= '</tr>';

        // Data rows.
        $totalceu = 0;

        foreach ($grades as $coursedata) {
            $mapping = $coursedata->mapping;
            $course = $coursedata->course;

            $coursename = htmlspecialchars($course->shortname . ' - ' . $course->fullname);

            $html .= '<tr>';
            $html .= '<td align="left">' . $coursename . '</td>';
            $html .= '<td align="center">' . htmlspecialchars($this->format_grade_display($coursedata->gradeletter, $coursedata->gradepercentage)) . '</td>';
            $html .= '<td align="center">' . number_format($mapping->ceuvalue, 2) . '</td>';
            $html .= '</tr>';

            $totalceu += $mapping->ceuvalue;
        }

        // Totals row.
        $html .= '<tr style="font-weight:bold;">';
        $html .= '<td align="right">TOTAL CEUs</td>';
        $html .= '<td align="center"></td>';
        $html .= '<td align="center">' . number_format($totalceu, 2) . '</td>';
        $html .= '</tr>';
        $html .= '</table>';

        // Write HTML table.
        $pdf->writeHTML($html, true, false, true, false, '');

        $pdf->Ln(5);
    }

    /**
     * Add footer with verification information
     *
     * @param pdf $pdf PDF object
     * @param bool $official Whether this is official
     */
    protected function add_footer($pdf, $official) {
        if ($official) {
            // Generate verification code (preserves original issue date across regenerations).
            require_once(__DIR__ . '/verification_generator.php');
            $verifier = new gradereport_transcript_verification_generator();
            $documenttype = $official ? 'official' : 'unofficial';
            $result = $verifier->generate_and_save($this->userid, $this->programid, $documenttype);
            $this->verificationcode = $result->code;
            $this->issuedate = $result->issuedate;

            // Issue date and verification code on same line (compact layout).
            $pdf->SetFont('helvetica', '', 8);
            $pdf->Cell(90, 5, 'Issue Date: ' . date('F d, Y', $this->issuedate), 0, 0, 'L');
            $pdf->Cell(90, 5, 'Verification Code: ' . $this->verificationcode, 0, 1, 'R');

            // Signature block (v1.0.47, v1.0.48): the school's signature block image or a line with name and title, and the date.
            $this->add_signature_block($pdf);
        } else {
            $pdf->SetFont('helvetica', 'I', 9);
            $pdf->Cell(0, 6, get_string('unofficialdisclaimer', 'gradereport_transcript'), 0, 1, 'C');
        }
    }

    /**
     * Add QR code for verification to current page (Phase 7)
     *
     * Adds a QR code at the bottom-right of the current page (page 2).
     * The QR code contains a URL to the public verification page.
     *
     * Uses TCPDF's built-in 2D barcode support for QR code generation.
     * v1.0.25: Calculates total space needed including label to prevent page break.
     *
     * @param pdf $pdf PDF object
     */
    protected function add_qr_code_to_page($pdf) {
        global $CFG;

        if (empty($this->verificationcode)) {
            return; // No verification code available.
        }

        // Create verification URL with absolute path.
        $verifyurl = $CFG->wwwroot . '/grade/report/transcript/verify.php?code=' . $this->verificationcode;

        // QR size: 25mm x 25mm
        $size = 25;

        // Check remaining space on current page.
        $currentY = $pdf->GetY();
        $pageHeight = 297;  // A4 page height in mm
        $bottomMargin = 15;
        $remainingSpace = $pageHeight - $bottomMargin - $currentY;

        // Position QR code at bottom-right corner.
        $x = 210 - 15 - $size - 5;  // Right edge - margin - QR size - padding = 165mm

        // v1.0.25: Calculate total space needed for QR code + label to prevent page break.
        // QR code: 25mm + gap: 1mm + label: 3mm + padding: 5mm = 34mm total
        $labelGap = 1;          // Gap between QR and label
        $labelHeight = 3;       // Label cell height
        $paddingBottom = 5;     // Bottom padding
        $totalNeeded = $size + $labelGap + $labelHeight + $paddingBottom;

        if ($remainingSpace >= $totalNeeded) {
            // Enough space - position at absolute bottom of page
            $y = $pageHeight - $bottomMargin - $size - 8;
        } else {
            // Not enough space - position after current content (prevents new page)
            $y = $currentY + 5;
        }

        // Add QR code using TCPDF's 2D barcode method.
        $style = [
            'border' => false,
            'padding' => 0,
            'fgcolor' => [0, 0, 0],
            'bgcolor' => false
        ];

        // Save current auto-page-break settings and disable to prevent unwanted page breaks.
        $bMargin = $pdf->getBreakMargin();
        $auto_page_break = $pdf->getAutoPageBreak();
        $pdf->SetAutoPageBreak(false, 0);

        $pdf->write2DBarcode(
            $verifyurl,              // Absolute URL.
            'QRCODE,H',              // QR code with high error correction.
            $x,
            $y,
            $size,
            $size,
            $style,
            'N'
        );

        // Add label below QR code.
        $pdf->SetFont('helvetica', '', 7);
        $pdf->SetXY($x, $y + $size + 1);
        $pdf->Cell($size, 3, get_string('scantoverify', 'gradereport_transcript'), 0, 0, 'C');

        // Restore original auto-page-break settings.
        $pdf->SetAutoPageBreak($auto_page_break, $bMargin);
    }

    /**
     * Check if minimum space is available on current page, add new page if needed
     *
     * @param pdf $pdf PDF object
     * @param float $requiredspace Required space in millimeters
     * @return bool True if new page was added, false if staying on current page
     */
    protected function ensure_minimum_space($pdf, $requiredspace) {
        $currentY = $pdf->GetY();
        $pageHeight = 297;  // A4 page height in mm
        $bottomMargin = 20;
        $remainingSpace = $pageHeight - $bottomMargin - $currentY;

        if ($remainingSpace < $requiredspace) {
            $pdf->AddPage();
            return true;
        }
        return false;
    }

    /**
     * Add academic information page (Page 2) - only for official transcripts
     *
     * v1.0.40: Dynamically renders all sections from the policies table in sort order.
     * Each section type is dispatched to its own render method.
     * Blank text sections are skipped. Verification + logo/QR always render at end.
     *
     * @param pdf $pdf PDF object
     */
    protected function add_academic_info_page($pdf) {
        global $DB;

        // Always start Academic Information on page 2 (back side).
        $pdf->AddPage();

        // Page heading.
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->Cell(0, 10, 'ACADEMIC INFORMATION', 0, 1, 'C');
        $pdf->Ln(5);

        // Load ALL sections from policies table for this school, sorted by sortorder.
        $sections = $DB->get_records('gradereport_transcript_policies',
            ['schoolid' => $this->school->id], 'sortorder ASC, id ASC');

        if (!empty($sections)) {
            // Dynamic section rendering based on policytype.
            foreach ($sections as $section) {
                switch ($section->policytype) {
                    case 'grading_scale':
                        $this->render_grading_scale_section($pdf, $section);
                        break;

                    case 'gpa_calculation':
                        $this->render_text_section($pdf, $section, true);
                        break;

                    case 'symbols':
                        $this->render_symbols_section($pdf, $section);
                        break;

                    case 'course_numbering':
                    case 'transfer_credit':
                    case 'custom':
                    default:
                        $this->render_text_section($pdf, $section, false);
                        break;
                }
            }
        } else {
            // Legacy fallback if no sections configured (edge case).
            $this->add_academic_info_page_legacy($pdf);
        }

        // Verification section + logo/QR code always render at end (not sortable).
        $this->render_verification_section($pdf);
        $this->render_logo_and_qr($pdf);
    }

    /**
     * Render grading scale table section on page 2
     *
     * Data comes from gradereport_transcript_gradescale table.
     * Title comes from the section record.
     *
     * @param pdf $pdf PDF object
     * @param \stdClass $section Section record from policies table
     */
    protected function render_grading_scale_section($pdf, $section) {
        global $DB;

        $this->ensure_minimum_space($pdf, 35);

        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 7, $section->title, 0, 1, 'L');

        // Load custom grading scale from database.
        $gradescale = $DB->get_records('gradereport_transcript_gradescale',
            ['schoolid' => $this->school->id], 'sortorder ASC');

        $html = '<table border="1" cellpadding="4" cellspacing="0" style="font-size:9pt;">';
        $html .= '<tr style="background-color:#CCCCCC;font-weight:bold;">';
        $html .= '<th width="20%" align="center">Letter Grade</th>';
        $html .= '<th width="30%" align="center">Percentage Range</th>';
        $html .= '<th width="20%" align="center">Grade Points (GPA)</th>';
        $html .= '<th width="30%" align="center">Quality</th>';
        $html .= '</tr>';

        if (empty($gradescale)) {
            // Fallback to default if no custom scale exists.
            $grades = [
                ['A', '90-100%', '4.0', 'Excellent'],
                ['B', '80-89%', '3.0', 'Good'],
                ['C', '70-79%', '2.0', 'Satisfactory'],
                ['D', '60-69%', '1.0', 'Poor'],
                ['F', 'Below 60%', '0.0', 'Failing'],
            ];

            foreach ($grades as $grade) {
                $html .= '<tr>';
                $html .= '<td align="center">' . $grade[0] . '</td>';
                $html .= '<td align="center">' . $grade[1] . '</td>';
                $html .= '<td align="center">' . $grade[2] . '</td>';
                $html .= '<td align="center">' . $grade[3] . '</td>';
                $html .= '</tr>';
            }
        } else {
            foreach ($gradescale as $row) {
                $percentagerange = ($row->minpercentage !== null && $row->maxpercentage !== null)
                    ? number_format($row->minpercentage, 0) . '-' . number_format($row->maxpercentage, 0) . '%'
                    : 'N/A';
                $gradepoints = ($row->gradepoints !== null)
                    ? number_format($row->gradepoints, 1)
                    : 'N/A';

                $html .= '<tr>';
                $html .= '<td align="center">' . htmlspecialchars($row->lettergrade) . '</td>';
                $html .= '<td align="center">' . $percentagerange . '</td>';
                $html .= '<td align="center">' . $gradepoints . '</td>';
                $html .= '<td align="center">' . htmlspecialchars($row->quality) . '</td>';
                $html .= '</tr>';
            }
        }

        $html .= '</table>';
        $pdf->writeHTML($html, true, false, true, false, '');
        $pdf->Ln(5);
    }

    /**
     * Render symbols/notations table section on page 2
     *
     * Data comes from gradereport_transcript_symbols table.
     * Title comes from the section record.
     *
     * @param pdf $pdf PDF object
     * @param \stdClass $section Section record from policies table
     */
    protected function render_symbols_section($pdf, $section) {
        global $DB;

        $this->ensure_minimum_space($pdf, 35);

        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 7, $section->title, 0, 1, 'L');
        $pdf->SetFont('helvetica', '', 9);

        $symbolsdb = $DB->get_records('gradereport_transcript_symbols',
            ['schoolid' => $this->school->id], 'sortorder ASC');

        $html = '<table border="1" cellpadding="3" cellspacing="0" style="font-size:9pt;">';
        $html .= '<tr style="background-color:#CCCCCC;font-weight:bold;">';
        $html .= '<th width="15%" align="center">Symbol</th>';
        $html .= '<th width="85%" align="left">Meaning</th>';
        $html .= '</tr>';

        if (empty($symbolsdb)) {
            // Fallback to default symbols if none exist.
            $symbols = [
                ['W', 'Withdrawn - Student officially withdrew from the course'],
                ['I', 'Incomplete - Coursework not completed within the term'],
                ['T', 'Transfer Credit - Credit earned at another institution'],
                ['P', 'Pass - Credit earned in pass/fail course'],
                ['AU', 'Audit - Course taken for no credit'],
                ['IP', 'In Progress - Course currently being taken'],
            ];

            foreach ($symbols as $symbol) {
                $html .= '<tr>';
                $html .= '<td align="center"><strong>' . $symbol[0] . '</strong></td>';
                $html .= '<td align="left">' . $symbol[1] . '</td>';
                $html .= '</tr>';
            }
        } else {
            foreach ($symbolsdb as $symbolrow) {
                $html .= '<tr>';
                $html .= '<td align="center"><strong>' . htmlspecialchars($symbolrow->symbol) . '</strong></td>';
                $html .= '<td align="left">' . htmlspecialchars($symbolrow->meaning) . '</td>';
                $html .= '</tr>';
            }
        }

        $html .= '</table>';
        $pdf->writeHTML($html, true, false, true, false, '');
        $pdf->Ln(5);
    }

    /**
     * Render a text section (gpa_calculation, course_numbering, transfer_credit, custom)
     *
     * Skips rendering entirely if content is empty/blank.
     * For gpa_calculation with $creditbasedonly=true, skips if program is not credit-based.
     *
     * @param pdf $pdf PDF object
     * @param \stdClass $section Section record from policies table
     * @param bool $creditbasedonly If true, only render for credit-based programs
     */
    protected function render_text_section($pdf, $section, $creditbasedonly = false) {
        // If credit-based only and program is not credit-based, skip.
        if ($creditbasedonly && $this->program->type !== 'creditbased') {
            return;
        }

        // If content is empty/blank, do NOT render this section.
        $content = trim($section->content ?? '');
        if ($content === '') {
            return;
        }

        $this->ensure_minimum_space($pdf, 20);

        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 7, $section->title, 0, 1, 'L');
        $pdf->SetFont('helvetica', '', 9);
        $pdf->MultiCell(0, 5, $content, 0, 'L');
        $pdf->Ln(3);
    }

    /**
     * Render verification section (always at end, not sortable)
     *
     * @param pdf $pdf PDF object
     */
    protected function render_verification_section($pdf) {
        if (empty($this->verificationcode)) {
            return;
        }

        $this->ensure_minimum_space($pdf, 25);

        global $CFG;

        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 7, get_string('transcriptverification', 'gradereport_transcript'), 0, 1, 'L');

        $pdf->SetFont('helvetica', '', 9);
        $pdf->MultiCell(0, 5, get_string('verificationinstructionsurl', 'gradereport_transcript'), 0, 'L');

        // Verification URL.
        $pdf->SetFont('helvetica', 'U', 9);
        $pdf->SetTextColor(0, 0, 255);
        $verifyurl = $CFG->wwwroot . '/grade/report/transcript/verify.php';
        $pdf->Cell(0, 5, $verifyurl, 0, 1, 'L');
        $pdf->SetTextColor(0, 0, 0);

        // Verification Code.
        $pdf->SetFont('helvetica', '', 9);
        $pdf->Cell(0, 5, get_string('enterverificationcode', 'gradereport_transcript') . ' ' . $this->verificationcode, 0, 1, 'L');
    }

    /**
     * Render school logo and QR code at bottom of page (always at end, not sortable)
     *
     * @param pdf $pdf PDF object
     */
    protected function render_logo_and_qr($pdf) {
        // Add school logo at bottom-left of page 2 (if available).
        $logoinfo = $this->get_school_logo_path();
        if ($logoinfo !== null) {
            $logosize = 25;

            $currentY = $pdf->GetY();
            $pageHeight = 297;  // A4 page height in mm.
            $bottomMargin = 15;
            $remainingSpace = $pageHeight - $bottomMargin - $currentY;

            if ($remainingSpace >= ($logosize + 10)) {
                $logoY = $pageHeight - $bottomMargin - $logosize - 8;
            } else {
                $logoY = $currentY + 5;
            }

            $dims = $this->calculate_logo_dimensions(
                $logoinfo['width'], $logoinfo['height'], $logosize, $logosize
            );

            $pdf->Image($logoinfo['path'], 15, $logoY, $dims['width'], $dims['height']);
        }

        // Add QR code at bottom-right of page 2.
        if (!empty($this->verificationcode)) {
            $this->add_qr_code_to_page($pdf);
        }
    }

    /**
     * Legacy fallback for academic info page when no sections are configured
     *
     * Preserves backward compatibility for schools that somehow have no policy records.
     *
     * @param pdf $pdf PDF object
     */
    protected function add_academic_info_page_legacy($pdf) {
        global $DB;

        // Grading Scale.
        $this->render_grading_scale_section($pdf, (object)['title' => 'GRADING SCALE']);

        // GPA Calculation (credit-based only).
        if ($this->program->type === 'creditbased') {
            $this->render_text_section($pdf, (object)[
                'title' => 'GRADE POINT AVERAGE (GPA) CALCULATION',
                'content' => 'GPA is calculated by dividing the total Quality Points earned by the total number of Credits attempted. Formula: GPA = Total Quality Points / Total Credits. Quality Points are calculated by multiplying the Grade Points (listed above) by the number of Credits for each course.',
            ], false);
        }

        // Symbols.
        $this->render_symbols_section($pdf, (object)['title' => 'SYMBOLS AND NOTATIONS']);

        // Course Numbering.
        $coursenumberingpolicy = $DB->get_field('gradereport_transcript_policies',
            'content', ['schoolid' => $this->school->id, 'policytype' => 'course_numbering']);
        if (empty($coursenumberingpolicy)) {
            $coursenumberingpolicy = 'Courses are identified by a program code followed by a course number (e.g., FSP-201). The program code represents the subject area or program of study, and the course number indicates the level and sequence of the course within that program.';
        }
        $this->render_text_section($pdf, (object)[
            'title' => 'COURSE NUMBERING SYSTEM',
            'content' => $coursenumberingpolicy,
        ], false);

        // Transfer Credit Policy.
        $transfercreditpolicy = $DB->get_field('gradereport_transcript_policies',
            'content', ['schoolid' => $this->school->id, 'policytype' => 'transfer_credit']);
        if (empty($transfercreditpolicy)) {
            $transfercreditpolicy = 'The acceptance and applicability of transfer credits and hours is subject to the sole discretion of the receiving institution. This institution makes no guarantee regarding the transferability of credits earned here to other institutions. Students are advised to consult with the receiving institution regarding their specific transfer credit policies before enrolling.';
        }
        $this->render_text_section($pdf, (object)[
            'title' => 'TRANSFER CREDIT POLICY',
            'content' => $transfercreditpolicy,
        ], false);
    }

    /**
     * Generate filename for PDF
     *
     * @param bool $official Whether this is official
     * @return string Filename
     */
    protected function generate_filename($official) {
        $type = $official ? 'Official' : 'Unofficial';
        $studentname = clean_filename(fullname($this->user));
        $programname = clean_filename($this->program->name);
        $date = date('Y-m-d');

        return "Transcript_{$type}_{$studentname}_{$programname}_{$date}.pdf";
    }

    /**
     * Get school logo file path and dimensions for use in PDF
     *
     * Retrieves the school logo from Moodle's File API and copies it to a temporary
     * location for use with TCPDF. Also gets image dimensions for aspect ratio calculations.
     * The temporary file is automatically cleaned up when the object is destroyed.
     *
     * Following Moodle 2025 File API best practices:
     * - Uses get_file_storage() to access File API
     * - Uses get_area_files() to retrieve files from specific file area
     * - Uses copy_content_to_temp() for temporary file creation
     * - Uses getimagesize() for dimension detection
     *
     * @return array|null Array with 'path', 'width', 'height', or null if no logo exists
     */
    public function get_school_logo_path() {
        // Return cached info if already retrieved.
        if ($this->logotemppath !== null) {
            return $this->logotemppath;
        }

        // Get file storage instance.
        $fs = get_file_storage();

        // Get system context.
        $context = context_system::instance();

        // Retrieve logo file from File API.
        // Component: gradereport_transcript
        // File area: schoollogo
        // Item ID: school ID
        $files = $fs->get_area_files(
            $context->id,
            'gradereport_transcript',
            'schoollogo',
            $this->school->id,
            'filename',
            false  // Do not include directories.
        );

        // Check if logo file exists.
        if (empty($files)) {
            return null;  // No logo uploaded.
        }

        // Get first (and should be only) file.
        $file = reset($files);

        // Copy file content to temporary location for TCPDF.
        // TCPDF requires a file path, not a stored_file object.
        $temppath = $file->copy_content_to_temp();

        // Get image dimensions for aspect ratio calculations.
        // This is required for guaranteed logo sizing (fitbox parameter is unreliable).
        $imagesize = getimagesize($temppath);
        if ($imagesize === false) {
            // Invalid or corrupted image file.
            @unlink($temppath);  // Clean up temp file.
            return null;
        }

        // Prepare logo info array.
        $logoinfo = [
            'path' => $temppath,
            'width' => $imagesize[0],   // Width in pixels.
            'height' => $imagesize[1],  // Height in pixels.
        ];

        // Cache the info for reuse.
        $this->logotemppath = $logoinfo;

        return $logoinfo;
    }

    /**
     * Calculate logo dimensions constrained within a maximum box
     *
     * Determines which dimension (width or height) to constrain to ensure the logo
     * fits within the specified maximum dimensions while maintaining aspect ratio.
     *
     * This is the GUARANTEED method for constraining images in TCPDF when the fitbox
     * parameter is unreliable. By setting one dimension to the max and the other to 0,
     * TCPDF automatically calculates the 0 dimension proportionally.
     *
     * Algorithm (from TCPDF community best practices):
     * - Calculate aspect ratios of both image and box
     * - If box is wider than image ratio → constrain height (set width=0)
     * - If box is narrower than image ratio → constrain width (set height=0)
     * - This ensures image NEVER exceeds max_width × max_height box
     *
     * @param int $imagewidth Image width in pixels
     * @param int $imageheight Image height in pixels
     * @param float $maxwidth Maximum width in mm
     * @param float $maxheight Maximum height in mm
     * @return array Array with 'width' and 'height' (one will be 0 for auto-calculate)
     */
    public function calculate_logo_dimensions($imagewidth, $imageheight, $maxwidth, $maxheight) {
        // Calculate aspect ratios.
        $boxratio = $maxwidth / $maxheight;
        $imageratio = $imagewidth / $imageheight;

        // Determine which dimension to constrain.
        if ($boxratio > $imageratio) {
            // Box is wider than image (tall/portrait image).
            // Constrain HEIGHT, let width auto-calculate.
            return ['width' => 0, 'height' => $maxheight];
        } else {
            // Box is narrower than image (wide/landscape image).
            // Constrain WIDTH, let height auto-calculate.
            return ['width' => $maxwidth, 'height' => 0];
        }
    }

    /**
     * Destructor
     *
     * Clean up temporary logo file if it exists.
     * Following Moodle best practices for resource cleanup.
     */
    public function __destruct() {
        // Clean up temporary logo file.
        if ($this->logotemppath !== null && is_array($this->logotemppath)) {
            if (isset($this->logotemppath['path']) && file_exists($this->logotemppath['path'])) {
                @unlink($this->logotemppath['path']);
            }
        }

        // Clean up temporary signature file (v1.0.47).
        if (is_array($this->signaturetemppath)) {
            if (isset($this->signaturetemppath['path']) && file_exists($this->signaturetemppath['path'])) {
                @unlink($this->signaturetemppath['path']);
            }
        }
    }

    /**
     * Get the school's signature image path and dimensions for use in PDF (v1.0.47)
     *
     * Same method as get_school_logo_path(): the file comes from Moodle's File API
     * (component gradereport_transcript, file area schoolsignature, item ID = school ID)
     * and is copied to a temporary file because TCPDF needs a file path.
     *
     * @return array|null Array with 'path', 'width', 'height', or null if no signature exists
     */
    public function get_school_signature_path() {
        if ($this->signaturetemppath !== null) {
            return $this->signaturetemppath === false ? null : $this->signaturetemppath;
        }

        $fs = get_file_storage();
        $context = context_system::instance();
        $files = $fs->get_area_files(
            $context->id,
            'gradereport_transcript',
            'schoolsignature',
            $this->school->id,
            'filename',
            false
        );

        if (empty($files)) {
            $this->signaturetemppath = false;
            return null;
        }

        $file = reset($files);
        $temppath = $file->copy_content_to_temp();
        $imagesize = getimagesize($temppath);
        if ($imagesize === false) {
            @unlink($temppath);
            $this->signaturetemppath = false;
            return null;
        }

        $this->signaturetemppath = [
            'path' => $temppath,
            'width' => $imagesize[0],
            'height' => $imagesize[1],
        ];

        return $this->signaturetemppath;
    }

    /**
     * Add the signature block to an official transcript (v1.0.47)
     *
     * Florida licensing boards (e.g. the Board of Massage Therapy) require the transcript
     * to be signed and to show the printed name of the signer and the date. The date is
     * the date the PDF is generated.
     *
     * With a signature image (v1.0.48): the image is the complete signature block as the
     * school prints it (signature, line, name and title) and is placed as is on the left;
     * the name and title fields are not printed. Without an image (v1.0.47 layout): a line
     * to sign by hand with the printed name and title below, shown only when a name is set.
     * Right side in both cases: the date over a line with "Date" below.
     *
     * @param pdf $pdf PDF object
     */
    protected function add_signature_block($pdf) {
        $siginfo = $this->get_school_signature_path();
        if ($siginfo === null && empty($this->school->signatoryname)) {
            return;
        }

        $leftx = 15;
        $linewidth = 80;
        $datex = 135;
        $datewidth = 60;

        if ($siginfo !== null) {
            // The whole block is the image; the date line sits level with its middle.
            $dims = $this->calculate_logo_dimensions($siginfo['width'], $siginfo['height'], 70, 24);
            $blockheight = max($dims['height'], 14) + 2;
        } else {
            $sigheight = 18;   // Space above the signature line, in mm.
            $blockheight = $sigheight + 16;
        }

        $pdf->Ln(6);
        $this->ensure_minimum_space($pdf, $blockheight);
        $top = $pdf->GetY();

        // Lines first, then text (as in v1.0.47).
        $pdf->SetLineWidth(0.3);
        if ($siginfo !== null) {
            $liney = $top + max($dims['height'], 14) / 2;
            $pdf->Line($datex, $liney, $datex + $datewidth, $liney);
            $pdf->Image($siginfo['path'], $leftx, $top, $dims['width'], $dims['height']);
        } else {
            $liney = $top + $sigheight;
            $pdf->Line($leftx, $liney, $leftx + $linewidth, $liney);
            $pdf->Line($datex, $liney, $datex + $datewidth, $liney);

            // Printed name and title under the signature line.
            $pdf->SetXY($leftx, $liney + 1);
            $pdf->SetFont('helvetica', 'B', 10);
            $pdf->Cell($linewidth, 5, $this->school->signatoryname, 0, 0, 'L');
            if (!empty($this->school->signatorytitle)) {
                $pdf->SetXY($leftx, $liney + 6);
                $pdf->SetFont('helvetica', '', 9);
                $pdf->Cell($linewidth, 5, $this->school->signatorytitle, 0, 0, 'L');
            }
        }

        // Date over its line, "Date" below.
        $pdf->SetFont('helvetica', '', 10);
        $pdf->SetXY($datex, $liney - 6);
        $pdf->Cell($datewidth, 5, date('m/d/Y'), 0, 0, 'C');
        $pdf->SetFont('helvetica', '', 9);
        $pdf->SetXY($datex, $liney + 1);
        $pdf->Cell($datewidth, 5, get_string('signaturedate', 'gradereport_transcript'), 0, 0, 'C');

        $pdf->SetY($top + $blockheight);
    }
}
