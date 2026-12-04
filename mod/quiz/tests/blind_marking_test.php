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
 * @copyright 2026 University College London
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

    /**
     * Create a quiz with finished attempts by students, the first with a recognisable name.
     *
     * @param int $extrastudents number of further students who also have a finished attempt.
     * @return array [quizobj, student, marker, extra students]
     */
    protected function setup_quiz_with_attempt(int $extrastudents = 0): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $quiz = $gen->create_module('quiz', ['course' => $course->id, 'blindmarking' => 1]);
        $student = $gen->create_and_enrol($course, 'student', ['firstname' => 'Zebediah', 'lastname' => 'Quuxington']);
        $marker = $gen->create_and_enrol($course, 'teacher');
        $questiongen = $gen->get_plugin_generator('core_question');
        $cat = $questiongen->create_question_category();
        $question = $questiongen->create_question('essay', null, ['category' => $cat->id]);
        quiz_add_quiz_question($question->id, $quiz, 0, 10);
        \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();

        $extra = [];
        for ($i = 0; $i < $extrastudents; $i++) {
            $extra[] = $gen->create_and_enrol($course, 'student');
        }
        $quizgen = $gen->get_plugin_generator('mod_quiz');
        foreach (array_merge([$student], $extra) as $user) {
            $this->setUser($user);
            $attempt = $quizgen->create_attempt($quiz->id, $user->id);
            $attemptobj = quiz_attempt::create($attempt->id);
            $attemptobj->process_submitted_actions(time(), false, [1 => ['answer' => 'Hello', 'answerformat' => FORMAT_HTML]]);
            $attemptobj->process_finish(time(), false);
        }
        return [quiz_settings::create($quiz->id), $student, $marker, $extra];
    }

    /**
     * Render a quiz report as the current user and return the HTML.
     *
     * @param string $mode report mode, for example 'overview'.
     * @param quiz_settings $quizobj
     * @return string
     */
    protected function render_report(string $mode, quiz_settings $quizobj): string {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/mod/quiz/report/reportlib.php');
        require_once($CFG->dirroot . "/mod/quiz/report/$mode/report.php");
        $classname = "quiz_{$mode}_report";
        $PAGE = new \moodle_page();
        $PAGE->set_url('/mod/quiz/report.php', ['id' => $quizobj->get_cmid(), 'mode' => $mode]);
        $PAGE->set_context($quizobj->get_context());
        $PAGE->set_cm($quizobj->get_cm(), $quizobj->get_course());
        $report = new $classname();
        ob_start();
        $report->display($quizobj->get_quiz(), $quizobj->get_cm(), $quizobj->get_course());
        return ob_get_clean();
    }

    public function test_reports_hide_identities_from_graders(): void {
        [$quizobj, $student, $marker] = $this->setup_quiz_with_attempt();
        $label = $quizobj->get_participant_label($student->id);

        $this->setUser($marker);
        foreach (['overview', 'responses'] as $mode) {
            $html = $this->render_report($mode, $quizobj);
            $this->assertStringContainsString($label, $html, $mode);
            $this->assertStringNotContainsString('Zebediah', $html, $mode);
            $this->assertStringNotContainsString('Quuxington', $html, $mode);
        }

        $this->setAdminUser();
        $html = $this->render_report('overview', quiz_settings::create($quizobj->get_quizid()));
        $this->assertStringContainsString('Zebediah', $html);
    }

    public function test_participant_column_output(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/report/reportlib.php');
        require_once($CFG->dirroot . '/mod/quiz/report/overview/report.php');
        [$quizobj, $s1] = $this->setup_quiz();
        $this->setAdminUser();
        $label = $quizobj->get_participant_label($s1->id);
        $table = new \quiz_overview_table(
            $quizobj->get_quiz(),
            $quizobj->get_context(),
            null,
            new \quiz_overview_options('overview', $quizobj->get_quiz(), $quizobj->get_cm(), null),
            new \core\dml\sql_join(),
            new \core\dml\sql_join(),
            [],
            null
        );
        $table->set_quiz_setting($quizobj);
        $attempt = (object) ['userid' => $s1->id, 'attempt' => 7];

        $out = $table->col_participant($attempt);
        $this->assertStringStartsWith($label, $out);
        $this->assertStringContainsString('review.php?attempt=7', $out);

        $table->download = 'csv';
        $this->assertSame($label, $table->col_participant($attempt));
    }

    public function test_participant_number_for_non_participant(): void {
        [$quizobj, $s1] = $this->setup_quiz();
        $outsider = $this->getDataGenerator()->create_user();
        $number = $quizobj->get_uniqueid_for_user($outsider->id);
        $this->assertNotEquals($quizobj->get_uniqueid_for_user($s1->id), $number);
        $this->assertSame($number, $quizobj->get_uniqueid_for_user($outsider->id));
    }

    public function test_allocation_only_adds_missing_users(): void {
        global $DB;
        [$quizobj, $s1, $s2] = $this->setup_quiz();
        $quizid = $quizobj->get_quizid();
        $id1 = $quizobj->get_uniqueid_for_user($s1->id);
        $count = $DB->count_records('quiz_user_mapping', ['quiz' => $quizid]);

        // Re-running with everyone mapped changes nothing.
        quiz_settings::allocate_unique_ids($quizid);
        $this->assertEquals($count, $DB->count_records('quiz_user_mapping', ['quiz' => $quizid]));

        // A newly enrolled student gets a row; existing numbers are untouched.
        $new = $this->getDataGenerator()->create_and_enrol($quizobj->get_course(), 'student');
        quiz_settings::allocate_unique_ids($quizid);
        $this->assertEquals($count + 1, $DB->count_records('quiz_user_mapping', ['quiz' => $quizid]));
        $this->assertTrue($DB->record_exists('quiz_user_mapping', ['quiz' => $quizid, 'userid' => $new->id]));
        $this->assertEquals($id1, $quizobj->get_uniqueid_for_user($s1->id));
    }

    public function test_non_participant_lookup_does_not_reallocate(): void {
        global $DB;
        [$quizobj, , , $teacher] = $this->setup_quiz();
        $number = $quizobj->get_uniqueid_for_user($teacher->id);
        $count = $DB->count_records('quiz_user_mapping', ['quiz' => $quizobj->get_quizid()]);

        // A student enrolled afterwards is not allocated by further lookups of the teacher.
        $this->getDataGenerator()->create_and_enrol($quizobj->get_course(), 'student');
        $this->assertEquals($number, $quizobj->get_uniqueid_for_user($teacher->id));
        $this->assertEquals($count, $DB->count_records('quiz_user_mapping', ['quiz' => $quizobj->get_quizid()]));
    }

    public function test_insert_tolerates_existing_mapping(): void {
        global $DB;
        [$quizobj, $s1] = $this->setup_quiz();
        $method = new \ReflectionMethod(quiz_settings::class, 'insert_user_mapping');
        $existing = $DB->insert_record('quiz_user_mapping', ['quiz' => $quizobj->get_quizid(), 'userid' => $s1->id]);
        $this->assertEquals($existing, $method->invoke(null, $quizobj->get_quizid(), $s1->id));
    }

    public function test_restore_without_user_data_resets_reveal(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        [$quizobj] = $this->setup_quiz();
        $this->setAdminUser();
        $this->preventResetByRollback();
        $quizobj->reveal_identities();
        $this->assertEquals(1, $DB->get_field('quiz', 'revealidentities', ['id' => $quizobj->get_quizid()]));

        $bc = new \backup_controller(
            \backup::TYPE_1ACTIVITY,
            $quizobj->get_cmid(),
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            get_admin()->id
        );
        $bc->get_plan()->get_setting('users')->set_status(\base_setting::NOT_LOCKED);
        $bc->get_plan()->get_setting('users')->set_value(false);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        $target = $this->getDataGenerator()->create_course();
        $rc = new \restore_controller(
            $backupid,
            $target->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            get_admin()->id,
            \backup::TARGET_CURRENT_ADDING
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->get_plan()->get_setting('users')->set_status(\base_setting::NOT_LOCKED);
        $rc->get_plan()->get_setting('users')->set_value(false);
        $rc->execute_plan();
        $rc->destroy();

        $restored = $DB->get_record('quiz', ['course' => $target->id], '*', MUST_EXIST);
        $this->assertEquals(1, $restored->blindmarking);
        $this->assertEquals(0, $restored->revealidentities);
    }

    public function test_submission_notification_hides_student(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        [$quizobj, $student, $marker] = $this->setup_quiz_with_attempt();
        $attempt = array_values(quiz_get_user_attempts($quizobj->get_quizid(), $student->id))[0];
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('mod/quiz:emailnotifysubmission', CAP_ALLOW, $roleid, $quizobj->get_context()->id);
        role_assign($roleid, $marker->id, $quizobj->get_context()->id);
        $this->preventResetByRollback();
        $sink = $this->redirectMessages();
        quiz_send_notification_messages(
            $quizobj->get_course(),
            $quizobj->get_quiz(),
            $attempt,
            $quizobj->get_context(),
            $quizobj->get_cm(),
            false
        );
        foreach ($sink->get_messages() as $message) {
            if ($message->useridto == $marker->id) {
                $this->assertStringNotContainsString('Zebediah', $message->fullmessage . $message->subject);
                $this->assertStringContainsString($quizobj->get_participant_label($student->id), $message->fullmessage);
                $this->assertNotEquals($student->id, $message->useridfrom);
                $custom = json_decode($message->customdata);
                $this->assertTrue($custom->blindmarking);
                $this->assertEquals($quizobj->get_uniqueid_for_user($student->id), $custom->uniqueidforuser);
                return;
            }
        }
        $this->fail('The marker was not notified.');
    }

    public function test_recent_activity_hidden_from_graders(): void {
        [$quizobj, , $marker] = $this->setup_quiz_with_attempt();
        $this->setUser($marker);
        $activities = [];
        $index = 0;
        quiz_get_recent_mod_activity($activities, $index, 0, $quizobj->get_courseid(), $quizobj->get_cmid());
        $this->assertEmpty($activities);

        $this->setAdminUser();
        quiz_get_recent_mod_activity($activities, $index, 0, $quizobj->get_courseid(), $quizobj->get_cmid());
        $this->assertCount(1, $activities);
    }

    public function test_participant_column_sorts_by_participant_number(): void {
        [$quizobj, $student, $marker, $extra] = $this->setup_quiz_with_attempt(2);
        $numbers = [];
        foreach (array_merge([$student], $extra) as $user) {
            $numbers[] = $quizobj->get_uniqueid_for_user($user->id);
        }
        sort($numbers);
        $this->setUser($marker);

        foreach ([SORT_ASC => $numbers, SORT_DESC => array_reverse($numbers)] as $direction => $expected) {
            $_GET['tsort'] = 'participant';
            $_GET['tdir'] = $direction;
            $html = $this->render_report('overview', $quizobj);
            preg_match_all('/Participant (\d+)/', $html, $matches);
            $this->assertEquals($expected, array_map('intval', array_values(array_unique($matches[1]))));
            unset($_GET['tsort'], $_GET['tdir']);
        }
    }

    public function test_reopen_confirmation_hides_identity(): void {
        global $DB;
        [$quizobj, $student, $marker] = $this->setup_quiz_with_attempt();
        $attempt = array_values(quiz_get_user_attempts($quizobj->get_quizid(), $student->id))[0];
        $DB->set_field('quiz_attempts', 'state', quiz_attempt::ABANDONED, ['id' => $attempt->id]);
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('mod/quiz:reopenattempts', CAP_ALLOW, $roleid, $quizobj->get_context()->id);
        role_assign($roleid, $marker->id, $quizobj->get_context()->id);

        $this->setUser($marker);
        $message = \mod_quiz\external\get_reopen_attempt_confirmation::execute($attempt->id);
        $this->assertStringContainsString($quizobj->get_participant_label($student->id), $message);
        $this->assertStringNotContainsString('Zebediah', $message);

        $this->setAdminUser();
        $this->assertStringContainsString(
            'Zebediah',
            \mod_quiz\external\get_reopen_attempt_confirmation::execute($attempt->id)
        );
    }

    public function test_grades_withheld_from_gradebook_until_reveal(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        [$quizobj, $student] = $this->setup_quiz_with_attempt();
        $quiz = $quizobj->get_quiz();
        $attempt = array_values(quiz_get_user_attempts($quiz->id, $student->id))[0];
        $DB->set_field('quiz_attempts', 'sumgrades', 5, ['id' => $attempt->id]);
        \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_final_grade($student->id);

        $grades = grade_get_grades($quiz->course, 'mod', 'quiz', $quiz->id, $student->id);
        $this->assertNull($grades->items[0]->grades[$student->id]->grade);

        $this->setAdminUser();
        $quizobj->reveal_identities();
        $grades = grade_get_grades($quiz->course, 'mod', 'quiz', $quiz->id, $student->id);
        $this->assertNotNull($grades->items[0]->grades[$student->id]->grade);
    }

    public function test_web_services_expose_flags_and_reveal(): void {
        [$quizobj, , $marker] = $this->setup_quiz_with_attempt();
        $quiz = $quizobj->get_quiz();

        $this->setAdminUser();
        $result = \mod_quiz_external::get_quizzes_by_courses([$quiz->course]);
        $result = \core_external\external_api::clean_returnvalue(
            \mod_quiz_external::get_quizzes_by_courses_returns(),
            $result
        );
        $this->assertEquals(1, $result['quizzes'][0]['blindmarking']);
        $this->assertEquals(0, $result['quizzes'][0]['revealidentities']);

        $this->setUser($marker);
        try {
            \mod_quiz\external\reveal_identities::execute($quiz->id);
            $this->fail('A grader without the capability must not be able to reveal.');
        } catch (\required_capability_exception $e) {
            $this->assertTrue(\mod_quiz\quiz_settings::create($quiz->id)->is_blind_marking());
        }

        $this->setAdminUser();
        \mod_quiz\external\reveal_identities::execute($quiz->id);
        $this->assertFalse(\mod_quiz\quiz_settings::create($quiz->id)->is_blind_marking());

        $this->expectException(\moodle_exception::class);
        \mod_quiz\external\reveal_identities::execute($quiz->id);
    }
}
