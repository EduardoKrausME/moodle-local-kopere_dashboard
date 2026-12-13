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
 * Company administration regression tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use context_system;
use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\repository\company_repository;
use koperedashboard_corporate\service\company_service;

/**
 * Company mutation and isolation tests.
 *
 * @covers \koperedashboard_corporate\service\company_service
 */
final class company_service_test extends advanced_testcase {
    /**
     * Verify normalized identifiers, duplicate rejection and reversible status.
     */
    public function test_create_update_and_status(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $service = new company_service();
        $id = $service->save((object)["name" => "Example", "idnumber" => "abc-1"]);
        $this->assertSame("ABC-1", $DB->get_field("koperedashboard_corp_company", "idnumber", ["id" => $id]));
        $this->assertArrayHasKey("idnumber", $service->validate(["name" => "Duplicate", "idnumber" => "abc-1"]));
        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record("koperedashboard_corp_member", (object)[
            "companyid" => $id, "userid" => $user->id, "status" => 1, "timecreated" => time(), "timemodified" => time(),
        ]);
        $service->save((object)["name" => "Renamed", "idnumber" => "ABC-1"], $id);
        $service->set_active($id, false);
        $this->assertEquals(0, $DB->get_field("koperedashboard_corp_company", "status", ["id" => $id]));
        $this->assertTrue($DB->record_exists("koperedashboard_corp_member", ["companyid" => $id, "userid" => $user->id]));
        $this->assertTrue($DB->record_exists("user", ["id" => $user->id, "deleted" => 0]));
        $service->set_active($id, true);
        $this->assertEquals(1, $DB->get_field("koperedashboard_corp_company", "status", ["id" => $id]));
    }

    /**
     * Verify that a delegated viewer cannot create companies.
     */
    public function test_viewer_cannot_create(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $context = context_system::instance();
        $role = $this->getDataGenerator()->create_role();
        assign_capability(company_access::VIEW, CAP_ALLOW, $role, $context->id);
        role_assign($role, $user->id, $context->id);
        $this->setUser($user);
        $this->expectException(\moodle_exception::class);
        (new company_service())->save((object)["name" => "Denied", "idnumber" => "denied"]);
    }

    /**
     * Verify scoped lookup and write denial across companies.
     */
    public function test_scoped_search_and_update(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $service = new company_service();
        $a = $service->save((object)["name" => "Alpha", "idnumber" => "A"]);
        $b = $service->save((object)["name" => "Beta", "idnumber" => "B"]);
        $user = $this->getDataGenerator()->create_user();
        $context = context_system::instance();
        $role = $this->getDataGenerator()->create_role();
        foreach ([company_access::VIEW, company_access::MANAGE_COMPANIES] as $cap) {
            assign_capability($cap, CAP_ALLOW, $role, $context->id);
        }
        role_assign($role, $user->id, $context->id);
        foreach (["view", "managecompanies"] as $permission) {
            $DB->insert_record("koperedashboard_corp_grant", (object)[
                "companyid" => $a, "userid" => $user->id, "permission" => $permission,
                "status" => 1, "timecreated" => time(), "timemodified" => time(),
            ]);
        }
        $this->setUser($user);
        $this->assertSame([$a], array_keys((new company_repository())->search("", -1, 0, 25)["records"]));
        $this->expectException(\moodle_exception::class);
        $service->save((object)["name" => "Denied", "idnumber" => "B"], $b);
    }
}
