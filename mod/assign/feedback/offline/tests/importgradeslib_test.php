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

namespace assignfeedback_offline;

use mod_assign_test_generator;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/csvlib.class.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/mod/assign/tests/generator.php');
require_once($CFG->dirroot . '/mod/assign/feedback/offline/importgradeslib.php');

/**
 * Tests for the offline grade importer, in particular blind marking identifiers.
 *
 * @package    assignfeedback_offline
 * @covers     \assignfeedback_offline_grade_importer
 * @copyright  2026 University College London
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class importgradeslib_test extends \advanced_testcase {
    use mod_assign_test_generator;

    /**
     * Build a CSV for the given record ids and read it back through the importer.
     *
     * The ids depend on the generated users, so the CSV can't be a static fixture.
     *
     * @param \mod_assign_testable_assign $assign
     * @param string[] $recordids Values for the record id column.
     * @return \stdClass[] The rows returned by the importer, in order.
     */
    private function import_rows(\mod_assign_testable_assign $assign, array $recordids): array {
        $csv = implode(',', [
            get_string('recordid', 'assign'),
            get_string('gradenoun'),
            get_string('lastmodifiedgrade', 'assign'),
        ]) . "\n";
        foreach ($recordids as $i => $recordid) {
            $csv .= $recordid . ',' . (50 + $i) . ',"Monday, 1 January 2024, 10:00 AM"' . "\n";
        }

        $iid = \csv_import_reader::get_new_iid('assignfeedback_offline');
        $importer = new \assignfeedback_offline_grade_importer($iid, $assign);
        $importer->parsecsv($csv);
        $this->assertTrue($importer->init());

        $rows = [];
        while ($row = $importer->next()) {
            $rows[] = $row;
        }
        $importer->close(true);
        return $rows;
    }

    /**
     * Service enabled: the CSV identifier looks like "abcdef1234-0123456789_7" and the user is found from the
     * participant number after the final underscore.
     */
    public function test_import_matches_users_by_number_after_underscore_when_service_enabled(): void {
        $this->resetAfterTest();
        set_config('useridentifier_service', 'useridentifier_hash\\plugin');
        set_config('useridentifier_key', 'test');

        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student1 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $student2 = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->setUser($teacher);
        $assign = $this->create_instance($course, ['blindmarking' => 1]);

        $id1 = $assign->get_blind_marking_user_identifier($student1->id, true);
        $id2 = $assign->get_blind_marking_user_identifier($student2->id, true);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{10}-[0-9a-f]{10}_\d+$/', $id1);

        // The last row has an unknown unique id and is skipped.
        $rows = $this->import_rows($assign, [$id1, $id2, 'abcdefghij-abcdefghij_999999']);

        $this->assertCount(2, $rows);
        $this->assertEquals($student1->id, $rows[0]->user->id);
        $this->assertEquals(50, $rows[0]->grade);
        $this->assertEquals($student2->id, $rows[1]->user->id);
        $this->assertEquals(51, $rows[1]->grade);
    }

    /**
     * Service disabled: the CSV identifier looks like "Participant 7" and the user is found from the number
     * after the "Participant " prefix.
     */
    public function test_import_matches_users_by_participant_number_when_service_disabled(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student1 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $student2 = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->setUser($teacher);
        $assign = $this->create_instance($course, ['blindmarking' => 1]);

        $id1 = $assign->get_blind_marking_user_identifier($student1->id, true);
        $id2 = $assign->get_blind_marking_user_identifier($student2->id, true);
        $this->assertMatchesRegularExpression('/^' . preg_quote(get_string('hiddenuser', 'assign'), '/') . '\d+$/', $id1);

        $rows = $this->import_rows($assign, [$id1, $id2]);

        $this->assertCount(2, $rows);
        $this->assertEquals($student1->id, $rows[0]->user->id);
        $this->assertEquals($student2->id, $rows[1]->user->id);
    }
}
