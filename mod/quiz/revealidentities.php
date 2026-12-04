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
 * Confirm and reveal student identities for a quiz that uses anonymous marking.
 *
 * @package   mod_quiz
 * @copyright 2026 University College London
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

$cmid = required_param('id', PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

$quizobj = \mod_quiz\quiz_settings::create_for_cmid($cmid);
require_login($quizobj->get_course(), false, $quizobj->get_cm());
$quizobj->require_capability('mod/quiz:revealidentities');

$url = new moodle_url('/mod/quiz/revealidentities.php', ['id' => $cmid]);
$PAGE->set_url($url);
$returnurl = $quizobj->view_url();

if (!$quizobj->get_quiz()->blindmarking || $quizobj->get_quiz()->revealidentities) {
    redirect($returnurl);
}

if ($confirm) {
    require_sesskey();
    $quizobj->reveal_identities();
    redirect(
        $returnurl,
        get_string('identitiesrevealed', 'quiz'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$PAGE->set_title(get_string('revealidentities', 'quiz'));
$PAGE->set_heading($quizobj->get_course()->fullname);
echo $OUTPUT->header();
$continue = new single_button(
    new moodle_url($url, ['confirm' => 1]),
    get_string('revealidentities', 'quiz'),
    'post',
    single_button::BUTTON_PRIMARY
);
$cancel = new single_button($returnurl, get_string('cancel'), 'get');
echo $OUTPUT->confirm(get_string('revealidentitiesconfirm', 'quiz'), $continue, $cancel);
echo $OUTPUT->footer();
