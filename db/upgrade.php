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
 * Upgrade script for transcript plugin
 *
 * @package   gradereport_transcript
 * @copyright 2025 COR4EDU
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Upgrade function for transcript plugin
 *
 * @param int $oldversion The old version of the plugin
 * @return bool True on success
 */
function xmldb_gradereport_transcript_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    // Upgrade to version 2025101902 - Add flexible hour types.
    if ($oldversion < 2025101902) {

        // Add clinicalhours column to courses table.
        $table = new xmldb_table('gradereport_transcript_courses');
        $field = new xmldb_field('clinicalhours', XMLDB_TYPE_NUMBER, '10, 2', null, null, null, '0', 'labhours');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add hour label columns to programs table.
        $table = new xmldb_table('gradereport_transcript_programs');

        // Hour 1 label (Theory Hours).
        $field = new xmldb_field('hour1label', XMLDB_TYPE_CHAR, '50', null, null, null, 'Theory Hours', 'gradescaleid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Hour 2 label (Lab Hours).
        $field = new xmldb_field('hour2label', XMLDB_TYPE_CHAR, '50', null, null, null, 'Lab Hours', 'hour1label');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Hour 3 label (Clinical Hours).
        $field = new xmldb_field('hour3label', XMLDB_TYPE_CHAR, '50', null, null, null, 'Clinical Hours', 'hour2label');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Transcript savepoint reached.
        upgrade_plugin_savepoint(true, 2025101902, 'gradereport', 'transcript');
    }

    // Upgrade to version 2025101915 - Reset capabilities to apply new context levels.
    if ($oldversion < 2025101915) {

        // Update capabilities from db/access.php.
        // This applies capability definitions (including context levels) from db/access.php
        // and re-applies archetype defaults to standard roles (Student, Teacher, etc.)
        update_capabilities('gradereport_transcript');

        // Transcript savepoint reached.
        upgrade_plugin_savepoint(true, 2025101915, 'gradereport', 'transcript');
    }

    // Upgrade to version 2025101925 - Phase 6.1: Request/Payment System.
    if ($oldversion < 2025101925) {

        // Define table gradereport_transcript_pricing to be created.
        $table = new xmldb_table('gradereport_transcript_pricing');

        // Adding fields to table gradereport_transcript_pricing.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('schoolid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('firstfree', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('officialprice', XMLDB_TYPE_NUMBER, '10, 2', null, null, null, '0.00');
        $table->add_field('unofficialprice', XMLDB_TYPE_NUMBER, '10, 2', null, null, null, '0.00');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        // Adding keys to table gradereport_transcript_pricing.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('schoolid', XMLDB_KEY_FOREIGN, ['schoolid'], 'gradereport_transcript_schools', ['id']);

        // Note: Foreign key automatically creates an index, no need for explicit index.
        // Each school should have only one pricing record (enforced at application level).

        // Conditionally launch create table for gradereport_transcript_pricing.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Define fields to be added to gradereport_transcript_requests.
        $table = new xmldb_table('gradereport_transcript_requests');

        // Add recipientname field (institution/company name).
        $field = new xmldb_field('recipientname', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'recipientaddress');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add recipientphone field.
        $field = new xmldb_field('recipientphone', XMLDB_TYPE_CHAR, '50', null, null, null, null, 'recipientname');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add price field.
        $field = new xmldb_field('price', XMLDB_TYPE_NUMBER, '10, 2', null, null, null, '0.00', 'notes');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add paymentstatus field.
        $field = new xmldb_field('paymentstatus', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'pending', 'price');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add paymentmethod field.
        $field = new xmldb_field('paymentmethod', XMLDB_TYPE_CHAR, '20', null, null, null, null, 'paymentstatus');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add invoicenumber field.
        $field = new xmldb_field('invoicenumber', XMLDB_TYPE_CHAR, '50', null, null, null, null, 'paymentmethod');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add invoicedate field.
        $field = new xmldb_field('invoicedate', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'invoicenumber');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add paiddate field.
        $field = new xmldb_field('paiddate', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'invoicedate');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Transcript savepoint reached.
        upgrade_plugin_savepoint(true, 2025101925, 'gradereport', 'transcript');
    }

    // Upgrade to version 2025101926 - Phase 6.2: Add delivery tracking fields.
    if ($oldversion < 2025101926) {

        // Define table gradereport_transcript_requests to be updated.
        $table = new xmldb_table('gradereport_transcript_requests');

        // Add deliverystatus field.
        $field = new xmldb_field('deliverystatus', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'pending', 'paiddate');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add deliverydate field.
        $field = new xmldb_field('deliverydate', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'deliverystatus');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add deliverynotes field.
        $field = new xmldb_field('deliverynotes', XMLDB_TYPE_TEXT, null, null, null, null, null, 'deliverydate');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add trackingnumber field.
        $field = new xmldb_field('trackingnumber', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'deliverynotes');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add receiptnumber field.
        $field = new xmldb_field('receiptnumber', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'trackingnumber');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add paymentnotes field.
        $field = new xmldb_field('paymentnotes', XMLDB_TYPE_TEXT, null, null, null, null, null, 'receiptnumber');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Transcript savepoint reached.
        upgrade_plugin_savepoint(true, 2025101926, 'gradereport', 'transcript');
    }

    // Upgrade to version 2025102207 - Add program completion dates for official transcripts.
    if ($oldversion < 2025102207) {

        // Define table gradereport_transcript_requests to be updated.
        $table = new xmldb_table('gradereport_transcript_requests');

        // Add programstartdate field.
        $field = new xmldb_field('programstartdate', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'approvaldate');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add completionstatus field.
        $field = new xmldb_field('completionstatus', XMLDB_TYPE_CHAR, '20', null, null, null, null, 'programstartdate');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add graduationdate field.
        $field = new xmldb_field('graduationdate', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'completionstatus');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add withdrawndate field.
        $field = new xmldb_field('withdrawndate', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'graduationdate');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Transcript savepoint reached.
        upgrade_plugin_savepoint(true, 2025102207, 'gradereport', 'transcript');
    }

    // Upgrade to version 2025102500 - Add transfer credits and custom grading scales.
    if ($oldversion < 2025102500) {

        // Define table gradereport_transcript_transfer to be created.
        $table = new xmldb_table('gradereport_transcript_transfer');

        // Adding fields to table gradereport_transcript_transfer.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('programid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('coursecode', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
        $table->add_field('coursename', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('grade', XMLDB_TYPE_CHAR, '10', null, null, null, null);
        $table->add_field('credits', XMLDB_TYPE_NUMBER, '10, 2', null, null, null, '0');
        $table->add_field('hours', XMLDB_TYPE_NUMBER, '10, 2', null, null, null, '0');
        $table->add_field('transfersymbol', XMLDB_TYPE_CHAR, '10', null, null, null, 'T');
        $table->add_field('institution', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        // Adding keys to table gradereport_transcript_transfer.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('programid', XMLDB_KEY_FOREIGN, ['programid'], 'gradereport_transcript_programs', ['id']);

        // Adding indexes to table gradereport_transcript_transfer.
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        $table->add_index('userid_program', XMLDB_INDEX_NOTUNIQUE, ['userid', 'programid']);

        // Conditionally launch create table for gradereport_transcript_transfer.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Define table gradereport_transcript_gradescale to be created.
        $table = new xmldb_table('gradereport_transcript_gradescale');

        // Adding fields to table gradereport_transcript_gradescale.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('schoolid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('lettergrade', XMLDB_TYPE_CHAR, '5', null, XMLDB_NOTNULL, null, null);
        $table->add_field('minpercentage', XMLDB_TYPE_NUMBER, '5, 2', null, null, null, '0');
        $table->add_field('maxpercentage', XMLDB_TYPE_NUMBER, '5, 2', null, null, null, '0');
        $table->add_field('gradepoints', XMLDB_TYPE_NUMBER, '3, 2', null, null, null, '0');
        $table->add_field('quality', XMLDB_TYPE_CHAR, '50', null, null, null, null);
        $table->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        // Adding keys to table gradereport_transcript_gradescale.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('schoolid', XMLDB_KEY_FOREIGN, ['schoolid'], 'gradereport_transcript_schools', ['id']);

        // Adding indexes to table gradereport_transcript_gradescale.
        $table->add_index('school_sort', XMLDB_INDEX_NOTUNIQUE, ['schoolid', 'sortorder']);

        // Conditionally launch create table for gradereport_transcript_gradescale.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Define table gradereport_transcript_symbols to be created.
        $table = new xmldb_table('gradereport_transcript_symbols');

        // Adding fields to table gradereport_transcript_symbols.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('schoolid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('symbol', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('meaning', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        // Adding keys to table gradereport_transcript_symbols.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('schoolid', XMLDB_KEY_FOREIGN, ['schoolid'], 'gradereport_transcript_schools', ['id']);

        // Adding indexes to table gradereport_transcript_symbols.
        $table->add_index('school_sort', XMLDB_INDEX_NOTUNIQUE, ['schoolid', 'sortorder']);

        // Conditionally launch create table for gradereport_transcript_symbols.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Create default grading scales and symbols for existing schools.
        $schools = $DB->get_records('gradereport_transcript_schools');
        foreach ($schools as $school) {
            gradereport_transcript_create_default_gradescale($school->id);
            gradereport_transcript_create_default_symbols($school->id);
        }

        // Transcript savepoint reached.
        upgrade_plugin_savepoint(true, 2025102500, 'gradereport', 'transcript');
    }

    // Upgrade to version 2025102510 - Add detailed hour fields to transfer credits.
    if ($oldversion < 2025102510) {

        // Define table gradereport_transcript_transfer to be updated.
        $table = new xmldb_table('gradereport_transcript_transfer');

        // Add theoryhours field.
        $field = new xmldb_field('theoryhours', XMLDB_TYPE_NUMBER, '10, 2', null, null, null, '0', 'hours');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add labhours field.
        $field = new xmldb_field('labhours', XMLDB_TYPE_NUMBER, '10, 2', null, null, null, '0', 'theoryhours');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add clinicalhours field.
        $field = new xmldb_field('clinicalhours', XMLDB_TYPE_NUMBER, '10, 2', null, null, null, '0', 'labhours');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Transcript savepoint reached.
        upgrade_plugin_savepoint(true, 2025102510, 'gradereport', 'transcript');
    }

    // Upgrade to version 2025102511 - Add course equivalency mapping table.
    if ($oldversion < 2025102511) {

        // Define table gradereport_transcript_equivalency to be created.
        $table = new xmldb_table('gradereport_transcript_equivalency');

        // Adding fields to table gradereport_transcript_equivalency.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('transferid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('programid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        // Adding keys to table gradereport_transcript_equivalency.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('transferid', XMLDB_KEY_FOREIGN, ['transferid'], 'gradereport_transcript_transfer', ['id']);
        $table->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $table->add_key('programid', XMLDB_KEY_FOREIGN, ['programid'], 'gradereport_transcript_programs', ['id']);

        // Adding indexes to table gradereport_transcript_equivalency.
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        $table->add_index('user_program', XMLDB_INDEX_NOTUNIQUE, ['userid', 'programid']);
        $table->add_index('transfer_course', XMLDB_INDEX_UNIQUE, ['transferid', 'courseid']);

        // Conditionally launch create table for gradereport_transcript_equivalency.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Transcript savepoint reached.
        upgrade_plugin_savepoint(true, 2025102511, 'gradereport', 'transcript');
    }

    // Upgrade to version 2025102514 - v1.0.20: Headers, footers, verification section, date format.
    if ($oldversion < 2025102514) {
        // No schema changes - only code improvements.
        // - Removed signature/seal footer section
        // - Added TCPDF header/footer with school branding and page numbers
        // - Moved verification code to Page 2 with URL
        // - Fixed American date format on verification page
        upgrade_plugin_savepoint(true, 2025102514, 'gradereport', 'transcript');
    }

    // Upgrade to version 2025102515 - v1.0.21: Fixed TCPDF implementation.
    if ($oldversion < 2025102515) {
        // No schema changes - only code improvements.
        // - Created transcript_pdf.php class extending pdf
        // - Properly overrode Header() and Footer() methods
        // - Fixed invalid setHeaderCallback/setFooterCallback usage
        upgrade_plugin_savepoint(true, 2025102515, 'gradereport', 'transcript');
    }

    // Upgrade to version 2025102516 - v1.0.22: Fixed method visibility and autoloading.
    if ($oldversion < 2025102516) {
        // No schema changes - only code improvements.
        // - Changed get_school_logo_path() and calculate_logo_dimensions() to public
        // - Removed manual require for transcript_pdf.php (uses Moodle autoloading)
        upgrade_plugin_savepoint(true, 2025102516, 'gradereport', 'transcript');
    }

    // Upgrade to version 2025102520 - Add excludefromgpa column for AACRAO compliance.
    if ($oldversion < 2025102520) {
        // Define field excludefromgpa to be added to gradereport_transcript_gradescale.
        $table = new xmldb_table('gradereport_transcript_gradescale');
        $field = new xmldb_field('excludefromgpa', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'gradepoints');

        // Conditionally launch add field excludefromgpa.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Set excludefromgpa=1 for common non-GPA grades per AACRAO standards.
        // P (Pass), CR (Credit), W (Withdrawal), I (Incomplete), IP (In Progress), WF (special case - has 0 points).
        $DB->execute("UPDATE {gradereport_transcript_gradescale}
                      SET excludefromgpa = 1
                      WHERE UPPER(lettergrade) IN ('P', 'CR', 'W', 'I', 'IP', 'WP', 'S', 'U', 'N/A')");

        // Transcript savepoint reached.
        upgrade_plugin_savepoint(true, 2025102520, 'gradereport', 'transcript');
    }

    // Upgrade to version 2025102522 - Add policies table for customizable academic policy text.
    if ($oldversion < 2025102522) {
        // Define table gradereport_transcript_policies to be created.
        $table = new xmldb_table('gradereport_transcript_policies');

        // Adding fields to table gradereport_transcript_policies.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('schoolid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('policytype', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
        $table->add_field('content', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        // Adding keys to table gradereport_transcript_policies.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('schoolid', XMLDB_KEY_FOREIGN, ['schoolid'], 'gradereport_transcript_schools', ['id']);

        // Adding indexes to table gradereport_transcript_policies.
        $table->add_index('school_policy', XMLDB_INDEX_UNIQUE, ['schoolid', 'policytype']);

        // Conditionally launch create table for gradereport_transcript_policies.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Transcript savepoint reached.
        upgrade_plugin_savepoint(true, 2025102522, 'gradereport', 'transcript');
    }

    // v1.0.32: Add gradebook category mapping support (experimental, versioned for easy removal).
    if ($oldversion < 2025110101) {
        // Define table gradereport_transcript_courses to be updated.
        $table = new xmldb_table('gradereport_transcript_courses');

        // Add mappingtype field (course or category).
        $field = new xmldb_field('mappingtype', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'course', 'ceuvalue');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add categoryid field (stores grade_categories.id when mappingtype='category').
        $field = new xmldb_field('categoryid', XMLDB_TYPE_INTEGER, '10', null, null, null, 0, 'mappingtype');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Set all existing records to mappingtype='course' for backward compatibility.
        $DB->execute("UPDATE {gradereport_transcript_courses} SET mappingtype = 'course' WHERE mappingtype IS NULL OR mappingtype = ''");

        // Transcript savepoint reached.
        upgrade_plugin_savepoint(true, 2025110101, 'gradereport', 'transcript');
    }

    // v1.0.33: Allow multiple category mappings per course (remove unique constraint).
    if ($oldversion < 2025110102) {
        $table = new xmldb_table('gradereport_transcript_courses');

        // Drop old unique index on (programid, courseid).
        $index = new xmldb_index('programcourse', XMLDB_INDEX_UNIQUE, ['programid', 'courseid']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        // Add non-unique index on programid for query performance.
        $index = new xmldb_index('programid_idx', XMLDB_INDEX_NOTUNIQUE, ['programid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Add composite unique index to prevent duplicate mappings.
        // This allows multiple categories from same course.
        $index = new xmldb_index('prog_course_map_cat', XMLDB_INDEX_UNIQUE,
            ['programid', 'courseid', 'mappingtype', 'categoryid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Transcript savepoint reached.
        upgrade_plugin_savepoint(true, 2025110102, 'gradereport', 'transcript');
    }

    // Upgrade to version 2025110107 - Redesign policies as sortable page 2 sections.
    if ($oldversion < 2025110107) {
        $table = new xmldb_table('gradereport_transcript_policies');

        // Step 1: Add 'title' field.
        $field = new xmldb_field('title', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'policytype');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Step 2: Add 'sortorder' field.
        $field = new xmldb_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'content');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Step 3: Change 'content' to allow NULL (for placeholder types like grading_scale, symbols).
        $field = new xmldb_field('content', XMLDB_TYPE_TEXT, null, null, null, null, null, 'title');
        $dbman->change_field_notnull($table, $field);

        // Step 4: Drop old unique index on (schoolid, policytype).
        $index = new xmldb_index('school_policy', XMLDB_INDEX_UNIQUE, ['schoolid', 'policytype']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        // Step 5: Add new non-unique index on (schoolid, sortorder).
        $index = new xmldb_index('school_sort', XMLDB_INDEX_NOTUNIQUE, ['schoolid', 'sortorder']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Step 6: Migrate existing data - set title and sortorder for existing policy records.
        $existingpolicies = $DB->get_records('gradereport_transcript_policies');
        foreach ($existingpolicies as $policy) {
            $update = new stdClass();
            $update->id = $policy->id;
            $update->timemodified = time();
            if ($policy->policytype === 'course_numbering') {
                $update->title = 'COURSE NUMBERING SYSTEM';
                $update->sortorder = 40;
            } else if ($policy->policytype === 'transfer_credit') {
                $update->title = 'TRANSFER CREDIT POLICY';
                $update->sortorder = 50;
            }
            $DB->update_record('gradereport_transcript_policies', $update);
        }

        // Step 7: Create default section entries for all schools.
        $schools = $DB->get_records('gradereport_transcript_schools');
        foreach ($schools as $school) {
            gradereport_transcript_create_default_policies($school->id);
        }

        // Transcript savepoint reached.
        upgrade_plugin_savepoint(true, 2025110107, 'gradereport', 'transcript');
    }

    // Upgrade to version 2025110109 - v1.0.42: Add credentialtype field to programs table.
    if ($oldversion < 2025110109) {
        $table = new xmldb_table('gradereport_transcript_programs');

        // Add credentialtype field (nullable for existing programs).
        $field = new xmldb_field('credentialtype', XMLDB_TYPE_CHAR, '50', null, null, null, null, 'name');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Transcript savepoint reached.
        upgrade_plugin_savepoint(true, 2025110109, 'gradereport', 'transcript');
    }

    // Upgrade to version 2025110110 - v1.0.43: Add student status table for per-student per-program status/dates.
    if ($oldversion < 2025110110) {

        // Define table gradereport_transcript_studentstatus to be created.
        $table = new xmldb_table('gradereport_transcript_studentstatus');

        // Adding fields to table gradereport_transcript_studentstatus.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('programid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('completionstatus', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('programstartdate', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('graduationdate', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('withdrawndate', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        // Adding keys to table gradereport_transcript_studentstatus.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('programid', XMLDB_KEY_FOREIGN, ['programid'], 'gradereport_transcript_programs', ['id']);

        // Adding indexes to table gradereport_transcript_studentstatus.
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        $table->add_index('user_program', XMLDB_INDEX_UNIQUE, ['userid', 'programid']);

        // Conditionally launch create table for gradereport_transcript_studentstatus.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Transcript savepoint reached.
        upgrade_plugin_savepoint(true, 2025110110, 'gradereport', 'transcript');
    }

    // v1.0.45: Add showpercentagegrade setting to schools table.
    if ($oldversion < 2025110112) {

        $table = new xmldb_table('gradereport_transcript_schools');
        $field = new xmldb_field('showpercentagegrade', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'logo');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Transcript savepoint reached.
        upgrade_plugin_savepoint(true, 2025110112, 'gradereport', 'transcript');
    }

    // v1.0.47: Add signer name and title to schools table (signature block on official transcripts).
    if ($oldversion < 2025110114) {

        $table = new xmldb_table('gradereport_transcript_schools');

        $field = new xmldb_field('signatoryname', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'showpercentagegrade');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('signatorytitle', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'signatoryname');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Transcript savepoint reached.
        upgrade_plugin_savepoint(true, 2025110114, 'gradereport', 'transcript');
    }

    // v1.0.49: Correct category mappings whose stored courseid is not the course the category belongs to.
    // Before v1.0.49 the add form saved the course chosen in its course list, independent of the category
    // chosen, so a mapping could point at a category in one course while storing another course; every
    // grade for it then printed "N/A". Each such mapping takes its category's course. A mapping whose
    // corrected values already exist as another row is left as it is (the unique index would refuse it).
    if ($oldversion < 2025110116) {

        $sql = "SELECT m.id, m.programid, m.categoryid, m.courseid, gc.courseid AS categorycourseid
                  FROM {gradereport_transcript_courses} m
                  JOIN {grade_categories} gc ON gc.id = m.categoryid
                 WHERE m.mappingtype = :mappingtype
                   AND m.categoryid > 0
                   AND gc.courseid <> m.courseid";
        $mismatched = $DB->get_records_sql($sql, ['mappingtype' => 'category']);

        foreach ($mismatched as $row) {
            $duplicate = $DB->record_exists('gradereport_transcript_courses', [
                'programid' => $row->programid,
                'courseid' => $row->categorycourseid,
                'mappingtype' => 'category',
                'categoryid' => $row->categoryid,
            ]);
            if ($duplicate) {
                continue;
            }
            $DB->update_record('gradereport_transcript_courses', (object)[
                'id' => $row->id,
                'courseid' => $row->categorycourseid,
                'timemodified' => time(),
            ]);
        }

        // Transcript savepoint reached.
        upgrade_plugin_savepoint(true, 2025110116, 'gradereport', 'transcript');
    }

    return true;
}

/**
 * Create default grading scale for a school
 *
 * Creates standard US 4.0 grading scale with A-F grades.
 * Called during initial school creation or upgrade migration.
 *
 * @param int $schoolid School ID
 */
function gradereport_transcript_create_default_gradescale($schoolid) {
    global $DB;

    // Check if school already has a grading scale.
    $existing = $DB->count_records('gradereport_transcript_gradescale', ['schoolid' => $schoolid]);
    if ($existing > 0) {
        return; // School already has a custom scale.
    }

    // Standard US grading scale (4.0 GPA system).
    $grades = [
        ['lettergrade' => 'A', 'minpercentage' => 90, 'maxpercentage' => 100, 'gradepoints' => 4.0, 'quality' => 'Excellent', 'sortorder' => 1],
        ['lettergrade' => 'B', 'minpercentage' => 80, 'maxpercentage' => 89, 'gradepoints' => 3.0, 'quality' => 'Good', 'sortorder' => 2],
        ['lettergrade' => 'C', 'minpercentage' => 70, 'maxpercentage' => 79, 'gradepoints' => 2.0, 'quality' => 'Satisfactory', 'sortorder' => 3],
        ['lettergrade' => 'D', 'minpercentage' => 60, 'maxpercentage' => 69, 'gradepoints' => 1.0, 'quality' => 'Poor', 'sortorder' => 4],
        ['lettergrade' => 'F', 'minpercentage' => 0, 'maxpercentage' => 59, 'gradepoints' => 0.0, 'quality' => 'Failing', 'sortorder' => 5],
    ];

    $timenow = time();

    foreach ($grades as $grade) {
        $record = (object)[
            'schoolid' => $schoolid,
            'lettergrade' => $grade['lettergrade'],
            'minpercentage' => $grade['minpercentage'],
            'maxpercentage' => $grade['maxpercentage'],
            'gradepoints' => $grade['gradepoints'],
            'quality' => $grade['quality'],
            'sortorder' => $grade['sortorder'],
            'timecreated' => $timenow,
            'timemodified' => $timenow,
        ];

        $DB->insert_record('gradereport_transcript_gradescale', $record);
    }
}

/**
 * Create default symbols/notations for a school
 *
 * Creates standard academic symbols (W, I, T, P, AU, IP).
 * Called during initial school creation or upgrade migration.
 *
 * @param int $schoolid School ID
 */
function gradereport_transcript_create_default_symbols($schoolid) {
    global $DB;

    // Check if school already has symbols.
    $existing = $DB->count_records('gradereport_transcript_symbols', ['schoolid' => $schoolid]);
    if ($existing > 0) {
        return; // School already has custom symbols.
    }

    // Standard academic symbols.
    $symbols = [
        ['symbol' => 'W', 'meaning' => 'Withdrawn - Student officially withdrew from the course', 'sortorder' => 1],
        ['symbol' => 'I', 'meaning' => 'Incomplete - Coursework not completed within the term', 'sortorder' => 2],
        ['symbol' => 'T', 'meaning' => 'Transfer Credit - Credit earned at another institution', 'sortorder' => 3],
        ['symbol' => 'P', 'meaning' => 'Pass - Credit earned in pass/fail course', 'sortorder' => 4],
        ['symbol' => 'AU', 'meaning' => 'Audit - Course taken for no credit', 'sortorder' => 5],
        ['symbol' => 'IP', 'meaning' => 'In Progress - Course currently being taken', 'sortorder' => 6],
    ];

    $timenow = time();

    foreach ($symbols as $symboldata) {
        $record = (object)[
            'schoolid' => $schoolid,
            'symbol' => $symboldata['symbol'],
            'meaning' => $symboldata['meaning'],
            'sortorder' => $symboldata['sortorder'],
            'timecreated' => $timenow,
            'timemodified' => $timenow,
        ];

        $DB->insert_record('gradereport_transcript_symbols', $record);
    }
}

/**
 * Create default page 2 section entries for a school
 *
 * Creates the 5 standard sections (grading_scale, gpa_calculation, symbols,
 * course_numbering, transfer_credit) with default titles, content, and sort order.
 * Skips sections that already exist for this school.
 *
 * Called during upgrade migration and when creating new schools.
 *
 * @param int $schoolid School ID
 */
function gradereport_transcript_create_default_policies($schoolid) {
    global $DB;

    $timenow = time();

    $defaults = [
        [
            'policytype' => 'grading_scale',
            'title'      => 'GRADING SCALE',
            'content'    => null,
            'sortorder'  => 10,
        ],
        [
            'policytype' => 'gpa_calculation',
            'title'      => 'GRADE POINT AVERAGE (GPA) CALCULATION',
            'content'    => 'GPA is calculated by dividing the total Quality Points earned by the total number of Credits attempted. Formula: GPA = Total Quality Points / Total Credits. Quality Points are calculated by multiplying the Grade Points (listed above) by the number of Credits for each course.',
            'sortorder'  => 20,
        ],
        [
            'policytype' => 'symbols',
            'title'      => 'SYMBOLS AND NOTATIONS',
            'content'    => null,
            'sortorder'  => 30,
        ],
        [
            'policytype' => 'course_numbering',
            'title'      => 'COURSE NUMBERING SYSTEM',
            'content'    => 'Courses are identified by a program code followed by a course number (e.g., FSP-201). The program code represents the subject area or program of study, and the course number indicates the level and sequence of the course within that program.',
            'sortorder'  => 40,
        ],
        [
            'policytype' => 'transfer_credit',
            'title'      => 'TRANSFER CREDIT POLICY',
            'content'    => 'The acceptance and applicability of transfer credits and hours is subject to the sole discretion of the receiving institution. This institution makes no guarantee regarding the transferability of credits earned here to other institutions. Students are advised to consult with the receiving institution regarding their specific transfer credit policies before enrolling.',
            'sortorder'  => 50,
        ],
    ];

    foreach ($defaults as $default) {
        // Skip if this type already exists for this school.
        $existing = $DB->get_record('gradereport_transcript_policies', [
            'schoolid'   => $schoolid,
            'policytype' => $default['policytype'],
        ]);

        if (!$existing) {
            $record = (object)[
                'schoolid'     => $schoolid,
                'policytype'   => $default['policytype'],
                'title'        => $default['title'],
                'content'      => $default['content'],
                'sortorder'    => $default['sortorder'],
                'timecreated'  => $timenow,
                'timemodified' => $timenow,
            ];
            $DB->insert_record('gradereport_transcript_policies', $record);
        }
    }
}
