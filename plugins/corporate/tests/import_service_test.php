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
 * CSV preview validation tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use koperedashboard_corporate\service\import_service;

/**
 * Test preview identity validation and atomic association.
 *
 * @covers \koperedashboard_corporate\service\import_service
 */
final class import_service_test extends advanced_testcase {
    /**
     * Parse a real CSV and reuse an account without changing its profile.
     */
    public function test_csv_existing_account(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $companyid = $DB->insert_record("koperedashboard_corp_company", (object)[
            "name" => "Example", "idnumber" => "EXAMPLE", "status" => 1,
            "timecreated" => time(), "timemodified" => time(),
        ]);
        $user = $this->getDataGenerator()->create_user([
            "username" => "corporatefixture", "email" => "fixture@example.test", "firstname" => "Original",
        ]);
        $service = new import_service();
        $rows = $service->parse((int)$companyid,
            "username,firstname,lastname,email\ncorporatefixture,Changed,Name,fixture@example.test\n");
        $plan = $service->plan((int)$companyid, $rows);
        $this->assertSame("associate", $plan[0]["action"]);
        $service->execute((int)$companyid, $plan);
        $this->assertSame("Original", $DB->get_field("user", "firstname", ["id" => $user->id]));
        $this->assertTrue($DB->record_exists("koperedashboard_corp_member",
            ["companyid" => $companyid, "userid" => $user->id, "status" => 1]));
    }

    /**
     * Direct callers must respect the same batch limit as the CSV parser.
     */
    public function test_direct_plan_row_limit(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $DB->insert_record("koperedashboard_corp_company", (object)[
            "name" => "Example", "idnumber" => "LIMIT", "status" => 1,
            "timecreated" => time(), "timemodified" => time(),
        ]);
        $row = ["username" => "fixture", "firstname" => "First", "lastname" => "Last",
            "email" => "fixture@example.test"];
        $this->expectException(\moodle_exception::class);
        (new import_service())->plan((int)$company, array_fill(0, 101, $row));
    }

}
