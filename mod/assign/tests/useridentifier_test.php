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

namespace mod_assign;

use backup;
use mod_assign_test_generator;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/mod/assign/tests/generator.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Tests for where assignment shows or stores the blind marking user identifier.
 *
 * @package    mod_assign
 * @category   test
 * @copyright  2026 University College London
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class useridentifier_test extends \advanced_testcase {
    use mod_assign_test_generator;

    /**
     * Enable the hash user identifier service.
     *
     * @param string $key The key to use.
     */
    private function enable_service(string $key = 'test'): void {
        set_config('useridentifier_service', 'useridentifier_hash\\plugin');
        set_config('useridentifier_key', $key);
    }

    /**
     * Create a course with a teacher, a student, and a blind marking assignment.
     *
     * @return array [course, teacher, student, assign]
     */
    private function create_blind_marking_assign(): array {
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($teacher);
        $assign = $this->create_instance($course, [
            'blindmarking' => 1,
            'assignsubmission_onlinetext_enabled' => 1,
        ]);
        return [$course, $teacher, $student, $assign];
    }

    /**
     * Submitting stores the identifier so it stays the same if the service key later changes.
     *
     * @covers \assign::get_blind_marking_user_identifier
     * @covers \assign::update_submission
     */
    public function test_submission_has_identifier_when_blind_marking_on(): void {
        global $DB;
        $this->resetAfterTest();
        $this->enable_service();
        [, , $student, $assign] = $this->create_blind_marking_assign();

        $original = \core_user\identifier\helper::get_user_identifier($student->id);
        $this->add_submission($student, $assign);

        $stored = $DB->get_field('assign_submission', 'useridentifier', [
            'assignment' => $assign->get_instance()->id,
            'userid' => $student->id,
        ]);
        $this->assertEquals($original, $stored);

        set_config('useridentifier_key', 'changed');
        $this->assertNotEquals($original, \core_user\identifier\helper::get_user_identifier($student->id));
        $this->assertEquals($original, $assign->get_blind_marking_user_identifier($student->id));
    }

    /**
     * A submission to an assignment with blind marking off has no stored identifier.
     *
     * @covers \assign::update_submission
     */
    public function test_submission_has_no_identifier_when_blind_marking_off(): void {
        global $DB;
        $this->resetAfterTest();
        $this->enable_service();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $assign = $this->create_instance($course, ['assignsubmission_onlinetext_enabled' => 1]);

        $this->add_submission($student, $assign);

        $this->assertNull($DB->get_field('assign_submission', 'useridentifier', [
            'assignment' => $assign->get_instance()->id,
            'userid' => $student->id,
        ]));
    }

    /**
     * The identifier is used as the name on the grader page, with the real name only for those who may see it.
     *
     * @covers \assign::fullname
     */
    public function test_fullname_uses_identifier(): void {
        global $DB;
        $this->resetAfterTest();
        $this->enable_service();
        [$course, $teacher, $student, $assign] = $this->create_blind_marking_assign();
        $identifier = \core_user\identifier\helper::get_user_identifier($student->id);
        $realname = fullname($student);

        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('mod/assign:viewblinddetails', CAP_ALLOW, $roleid, $assign->get_context()->id, true);
        $this->setUser($teacher);
        $name = $assign->fullname($student);
        $this->assertStringContainsString($identifier, $name);
        $this->assertStringContainsString($realname, $name);

        assign_capability('mod/assign:viewblinddetails', CAP_PROHIBIT, $roleid, $assign->get_context()->id, true);
        $this->assertEquals($identifier, $assign->fullname($student));
    }

    /**
     * The download all submissions folder and file prefix uses the identifier and participant number.
     *
     * @covers \mod_assign\downloader::get_student_prefix
     */
    public function test_download_prefix_uses_identifier(): void {
        $this->resetAfterTest();
        $this->enable_service();
        [, , $student, $assign] = $this->create_blind_marking_assign();

        $downloader = new downloader($assign);
        $method = new \ReflectionMethod(downloader::class, 'get_student_prefix');
        $prefix = $method->invoke($downloader, $student);

        $identifier = \core_user\identifier\helper::get_user_identifier($student->id);
        $expected = clean_filename(str_replace(' ', '_', $identifier . '_' . $assign->get_uniqueid_for_user($student->id)));
        $this->assertEquals($expected, $prefix);
        $this->assertStringNotContainsString(fullname($student), $prefix);
    }

    /**
     * Annotated PDF feedback file names use the identifier instead of the student's name.
     *
     * @covers \assignfeedback_editpdf\document_services::get_downloadable_feedback_filename
     */
    public function test_editpdf_filename_uses_identifier(): void {
        $this->resetAfterTest();
        $this->enable_service();
        [, , $student, $assign] = $this->create_blind_marking_assign();
        $this->add_submission($student, $assign);

        $method = new \ReflectionMethod(\assignfeedback_editpdf\document_services::class, 'get_downloadable_feedback_filename');
        $filename = $method->invoke(null, $assign, $student->id, -1);

        $identifier = \core_user\identifier\helper::get_user_identifier($student->id);
        $this->assertStringStartsWith(clean_filename(str_replace('_', ' ', $identifier) . '_'), $filename);
        $this->assertStringNotContainsString(fullname($student), $filename);
    }

    /**
     * A team member who hasn't submitted is shown to the grader by identifier, or "Participant N" if there is no service.
     *
     * @covers \assign::get_submission_group_members_who_have_not_submitted
     */
    public function test_identifier_team_members_not_submitted(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
        $this->setUser($teacher);
        $assign = $this->create_instance($course, [
            'blindmarking' => 1,
            'teamsubmission' => 1,
            'requireallteammemberssubmit' => 1,
        ]);

        $members = $assign->get_submission_group_members_who_have_not_submitted($group->id, false);
        $this->assertCount(1, $members);
        $this->assertEquals(
            get_string('hiddenuser', 'assign') . $assign->get_uniqueid_for_user($student->id),
            reset($members)->alias
        );

        $this->enable_service();
        $members = $assign->get_submission_group_members_who_have_not_submitted($group->id, false);
        $this->assertEquals(
            \core_user\identifier\helper::get_user_identifier($student->id),
            reset($members)->alias
        );
    }

    /**
     * The stored identifier survives backup and restore.
     *
     * @covers \backup_assign_activity_structure_step
     * @covers \restore_assign_activity_structure_step
     */
    public function test_identifier_backup_and_restore(): void {
        global $CFG, $DB, $USER;
        $this->resetAfterTest();
        $this->enable_service();
        [$course, , $student, $assign] = $this->create_blind_marking_assign();
        $this->add_submission($student, $assign);
        $original = \core_user\identifier\helper::get_user_identifier($student->id);
        $this->setAdminUser();

        $CFG->backup_file_logger_level = backup::LOG_NONE;
        $bc = new \backup_controller(
            backup::TYPE_1COURSE,
            $course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value(true);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $CFG->tempdir . '/backup/' . $backupid);

        // Change the key so a regenerated identifier would differ from the stored one.
        set_config('useridentifier_key', 'changed');

        $categoryid = $DB->get_field('course_categories', 'id', ['parent' => 0], IGNORE_MULTIPLE);
        $newcourseid = \restore_dbops::create_new_course('Restored course', 'R1', $categoryid);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $newassign = $DB->get_record('assign', ['course' => $newcourseid], '*', MUST_EXIST);
        $restored = $DB->get_records('assign_submission', ['assignment' => $newassign->id]);
        $this->assertCount(1, $restored);
        $this->assertEquals($original, reset($restored)->useridentifier);
    }
}
