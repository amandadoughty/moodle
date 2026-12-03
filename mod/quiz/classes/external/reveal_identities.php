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

namespace mod_quiz\external;

use core_external\external_api;
use core_external\external_description;
use core_external\external_function_parameters;
use core_external\external_value;
use mod_quiz\quiz_settings;
use moodle_exception;

/**
 * Web service method for revealing student identities in an anonymously marked quiz.
 *
 * @package    mod_quiz
 * @copyright  2026 University College London
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reveal_identities extends external_api {
    /**
     * Declare the method parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'quizid' => new external_value(PARAM_INT, 'The id of the quiz'),
        ]);
    }

    /**
     * Reveal the identities of the students in a quiz.
     *
     * @param int $quizid the id of the quiz.
     */
    public static function execute(int $quizid): void {
        ['quizid' => $quizid] = self::validate_parameters(self::execute_parameters(), ['quizid' => $quizid]);

        $quizobj = quiz_settings::create($quizid);
        self::validate_context($quizobj->get_context());
        $quizobj->require_capability('mod/quiz:revealidentities');

        if (!$quizobj->reveal_identities()) {
            throw new moodle_exception('revealidentitiesnotavailable', 'quiz');
        }
    }

    /**
     * Define the webservice response.
     *
     * @return external_description|null always null.
     */
    public static function execute_returns(): ?external_description {
        return null;
    }
}
