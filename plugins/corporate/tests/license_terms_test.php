<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Licence accounting unit tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use koperedashboard_corporate\service\license_terms;

/**
 * Verify validity, reuse, unlimited and overcommit calculations.
 *
 * @covers \koperedashboard_corporate\service\license_terms
 */
final class license_terms_test extends advanced_testcase {
    /**
     * Verify exact time boundaries and inactive catalogue.
     */
    public function test_validity(): void {
        $lot = (object)["quantity" => 10, "unlimited" => 0, "reusable" => 1,
            "status" => 1, "validfrom" => 100, "validuntil" => 200];
        $this->assertSame(0, license_terms::availability($lot, [], 99, true)["available"]);
        $this->assertSame(10, license_terms::availability($lot, [], 100, true)["available"]);
        $this->assertSame(0, license_terms::availability($lot, [], 200, true)["available"]);
        $this->assertSame(0, license_terms::availability($lot, [], 100, false)["available"]);
    }

    /**
     * Verify released units are reusable only with the matching policy.
     */
    public function test_reuse_and_unlimited(): void {
        $lot = (object)["quantity" => 10, "unlimited" => 0, "reusable" => 1,
            "status" => 1, "validfrom" => 0, "validuntil" => 0];
        $rows = [(object)["units" => 3, "status" => license_terms::RELEASED],
            (object)["units" => 4, "status" => license_terms::COMMITTED],
            (object)["units" => 2, "status" => license_terms::CONSUMED]];
        $this->assertSame(4, license_terms::availability($lot, $rows, 100, true)["available"]);
        $lot->reusable = 0;
        $this->assertSame(1, license_terms::availability($lot, $rows, 100, true)["available"]);
        $lot->quantity = 2;
        $this->assertTrue(license_terms::availability($lot, $rows, 100, true)["overcommitted"]);
        $this->assertSame(0, license_terms::availability($lot, $rows, 100, true)["available"]);
        $lot->unlimited = 1;
        $this->assertNull(license_terms::availability($lot, $rows, 100, true)["available"]);
        $this->assertTrue(license_terms::availability($lot, $rows, 100, true)["unlimited"]);
    }

    /**
     * Reject invalid time boundaries.
     */
    public function test_invalid_terms(): void {
        $this->expectException(\moodle_exception::class);
        license_terms::normalize((object)["quantity" => 5, "unlimited" => 0, "reusable" => 1,
            "status" => 1, "validfrom" => 200, "validuntil" => 100]);
    }
}
