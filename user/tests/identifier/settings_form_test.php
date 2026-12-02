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

namespace core_user\identifier;

/**
 * Unit tests for the user identifier settings form.
 *
 * @package   core_user
 * @copyright 2026 onwards Catalyst IT EU {@link https://catalyst-eu.net}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \core_user\identifier\settings_form
 */
final class settings_form_test extends \advanced_testcase {
    /**
     * Only a listed service, including none, passes validation.
     */
    public function test_validation(): void {
        global $CFG;
        require_once($CFG->libdir . '/formslib.php');
        $this->resetAfterTest();

        $form = new settings_form();

        $this->assertEmpty($form->validation(['useridentifier_service' => ''], []));
        $this->assertEmpty($form->validation(['useridentifier_service' => \useridentifier_hash\plugin::class], []));

        $errors = $form->validation(['useridentifier_service' => 'not\\a\\service'], []);
        $this->assertArrayHasKey('useridentifier_service', $errors);
        $this->assertSame(get_string('type_useridentifier_service_error', 'plugin'), $errors['useridentifier_service']);
    }
}
