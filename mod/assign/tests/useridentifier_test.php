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

use mod_assign_test_generator;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/mod/assign/tests/generator.php');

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
}
