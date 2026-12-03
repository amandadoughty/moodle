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

namespace mod_quiz;

/**
 * Tests for anonymous (blind) marking in quiz.
 *
 * @package   mod_quiz
 * @category  test
 * @copyright 2024 The Open University
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_quiz\quiz_settings
 * @covers    \mod_quiz\local\reports\attempts_report_table::col_participant
 * @covers    \mod_quiz\local\reports\attempts_report::add_user_columns
 * @covers    \mod_quiz\local\reports\attempts_report::configure_user_columns
 */
final class blind_marking_test extends \advanced_testcase {
    /**
     * Create a course, a quiz and users.
     *
     * @param int $blindmarking whether blind marking is on.
     * @return array [quizobj, student1, student2, teacher, manager]
     */
    protected function setup_quiz(int $blindmarking = 1): array {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $quiz = $gen->create_module('quiz', ['course' => $course->id, 'blindmarking' => $blindmarking]);
        $s1 = $gen->create_and_enrol($course, 'student');
        $s2 = $gen->create_and_enrol($course, 'student');
        $teacher = $gen->create_and_enrol($course, 'teacher');
        $manager = $gen->create_and_enrol($course, 'editingteacher');
        $quizobj = quiz_settings::create($quiz->id);
        return [$quizobj, $s1, $s2, $teacher, $manager];
    }

    public function test_identities_hidden_from_graders_only(): void {
        [$quizobj, , , $teacher] = $this->setup_quiz();
        $this->setUser($teacher);
        $this->assertTrue($quizobj->should_hide_identities());

        $this->setAdminUser();
        $this->assertFalse($quizobj->should_hide_identities());
    }

    public function test_not_hidden_when_setting_off(): void {
        [$quizobj, , , $teacher] = $this->setup_quiz(0);
        $this->setUser($teacher);
        $this->assertFalse($quizobj->should_hide_identities());
    }

    public function test_participant_numbers_are_stable_and_unique(): void {
        [$quizobj, $s1, $s2] = $this->setup_quiz();
        $id1 = $quizobj->get_uniqueid_for_user($s1->id);
        $id2 = $quizobj->get_uniqueid_for_user($s2->id);
        $this->assertNotEquals($id1, $id2);
        $this->assertEquals($id1, $quizobj->get_uniqueid_for_user($s1->id));
        $this->assertEquals($s2->id, $quizobj->get_user_id_for_uniqueid($id2));
        $this->assertEquals('Participant ' . $id1, $quizobj->get_participant_label($s1->id));
        $this->assertEquals('Participant_' . $id1, $quizobj->get_participant_filename($s1->id));
    }

    public function test_reveal_identities(): void {
        [$quizobj, $s1, , $teacher, $manager] = $this->setup_quiz();

        $this->setUser($teacher);
        try {
            $quizobj->reveal_identities();
            $this->fail('Expected a required_capability_exception');
        } catch (\required_capability_exception $e) {
            $this->assertTrue($quizobj->should_hide_identities());
        }

        $this->setUser($manager);
        $sink = $this->redirectEvents();
        $this->assertTrue($quizobj->reveal_identities());
        $events = $sink->get_events();
        $this->assertInstanceOf(\mod_quiz\event\identities_revealed::class, end($events));
        $this->assertFalse($quizobj->reveal_identities());

        $this->setUser($teacher);
        $this->assertFalse($quizobj->should_hide_identities());
        $this->assertFalse(quiz_settings::create($quizobj->get_quizid())->is_blind_marking());
    }
}
