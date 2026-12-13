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
 * Manager authorization regression tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use context_system;
use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\repository\grant_repository;
use koperedashboard_corporate\service\manager_service;

/**
 * Test manager delegation, scope and revocation.
 *
 * @covers \koperedashboard_corporate\service\manager_service
 */
final class manager_service_test extends advanced_testcase {
    /**
     * Create a company fixture.
     *
     * @param string $code Unique company code.
     * @return int
     */
    private function company(string $code): int {
        global $DB;
        return (int)$DB->insert_record("koperedashboard_corp_company", (object)[
            "name" => $code, "idnumber" => $code, "status" => 1,
            "timecreated" => time(), "timemodified" => time(),
        ]);
    }

    /**
     * Create an actor with explicitly assigned native corporate capabilities.
     *
     * @return \stdClass
     */
    private function actor(): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        $context = context_system::instance();
        foreach (company_access::operation_capabilities() as $capability) {
            assign_capability($capability, CAP_ALLOW, $role, $context->id);
        }
        role_assign($role, $user->id, $context->id);
        return $user;
    }

    /**
     * Verify multiple companies, idempotence and isolated revocation.
     */
    public function test_multiple_companies_and_revocation(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $a = $this->company("A");
        $b = $this->company("B");
        $target = $this->actor();
        $service = new manager_service();
        $service->save($a, (int)$target->id, ["view", "managecompanies"]);
        $service->save($b, (int)$target->id, ["view"]);
        $service->save($b, (int)$target->id, ["view"]);
        $this->assertEquals(3, $DB->count_records("koperedashboard_corp_grant", ["userid" => $target->id]));
        $service->save($a, (int)$target->id, []);
        $this->assertSame([], (new grant_repository())->active_permissions($a, (int)$target->id));
        $this->assertSame(["view"], (new grant_repository())->active_permissions($b, (int)$target->id));
        $this->setUser($target);
        $access = new company_access();
        $this->assertFalse($access->can_access($a));
        $this->assertTrue($access->can_access($b));
        $this->assertFalse(has_capability("local/kopere_dashboard:view", context_system::instance()));
    }

    /**
     * Verify scope, self-edit and higher permission denial.
     */
    public function test_delegation_boundaries(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $a = $this->company("A");
        $b = $this->company("B");
        $actor = $this->actor();
        $target = $this->actor();
        $higher = $this->actor();
        $outside = $this->actor();
        $service = new manager_service();
        $service->save($a, (int)$actor->id, ["view", "managemanagers"]);
        $service->save($a, (int)$target->id, ["view"]);
        $service->save($a, (int)$higher->id, ["view", "managecompanies"]);
        $service->save($b, (int)$outside->id, ["view"]);
        $this->setUser($actor);
        $this->assertTrue($service->can_edit_target($a, (int)$target->id));
        $this->assertFalse($service->can_edit_target($a, (int)$actor->id));
        $this->assertFalse($service->can_edit_target($a, (int)$higher->id));
        $this->assertFalse($service->can_edit_target($a, (int)$outside->id));
        $this->assertFalse($service->can_edit_target($b, (int)$outside->id));
        $this->assertSame(["view"], array_keys($service->delegable($a)));
        $this->expectException(\moodle_exception::class);
        $service->save($a, (int)$target->id, ["view", "managecompanies"]);
    }

    /**
     * Verify that delegated managers cannot create other delegators.
     */
    public function test_no_recursive_delegation(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $a = $this->company("A");
        $actor = $this->actor();
        $target = $this->actor();
        $service = new manager_service();
        $service->save($a, (int)$actor->id, ["view", "managemanagers"]);
        $service->save($a, (int)$target->id, ["view"]);
        $this->setUser($actor);
        $this->expectException(\moodle_exception::class);
        $service->save($a, (int)$target->id, ["view", "managemanagers"]);
    }
}
