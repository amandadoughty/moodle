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
 * Unit tests for the user identifier helper.
 *
 * @package   core_user
 * @copyright 2026 onwards Catalyst IT EU {@link https://catalyst-eu.net}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \core_user\identifier\helper
 */
final class helper_test extends \advanced_testcase {
    /**
     * Without a configured service there is no active service and no identifier.
     */
    public function test_no_active_service(): void {
        $this->resetAfterTest();

        set_config('useridentifier_service', '');
        $this->assertNull(helper::get_active_service());
        $this->assertNull(helper::get_user_identifier(123));

        // A class that does not exist is treated as no service.
        set_config('useridentifier_service', 'useridentifier_missing\\plugin');
        $this->assertNull(helper::get_active_service());
        $this->assertNull(helper::get_user_identifier(123));
    }

    /**
     * The configured service is used to produce the identifier, with the configured key.
     */
    public function test_active_service(): void {
        $this->resetAfterTest();

        set_config('useridentifier_service', \useridentifier_hash\plugin::class);
        set_config('useridentifier_key', 'first');

        $service = helper::get_active_service();
        $this->assertInstanceOf(\useridentifier_hash\plugin::class, $service);
        $this->assertSame('first', helper::get_key());
        $this->assertSame($service->get_user_identifier(123, 'first'), helper::get_user_identifier(123));

        // Changing the key refreshes every identifier.
        set_config('useridentifier_key', 'second');
        $this->assertSame('second', helper::get_key());
        $this->assertSame($service->get_user_identifier(123, 'second'), helper::get_user_identifier(123));
        $this->assertNotSame($service->get_user_identifier(123, 'first'), helper::get_user_identifier(123));
    }

    /**
     * The list of services always offers none, and includes installed useridentifier plugins.
     */
    public function test_get_services(): void {
        $services = helper::get_services();

        $this->assertArrayHasKey('', $services);
        $this->assertSame(get_string('none', 'core'), $services['']);
        $this->assertArrayHasKey(\useridentifier_hash\plugin::class, $services);
        $this->assertSame(get_string('pluginname', 'useridentifier_hash'), $services[\useridentifier_hash\plugin::class]);
    }
}
