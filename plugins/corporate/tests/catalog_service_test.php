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
 * Company catalogue regression tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use context_system;
use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\repository\catalog_repository;
use koperedashboard_corporate\service\catalog_service;

/**
 * Test catalogue isolation, native visibility and academic preservation.
 *
 * @covers \koperedashboard_corporate\service\catalog_service
 */
final class catalog_service_test extends advanced_testcase {
    /**
     * Create company fixture.
     *
     * @param string $code Company code.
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
     * Verify idempotent association and academic data preservation.
     */
    public function test_idempotent_catalogue(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $this->company("A");
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $before = $DB->count_records("user_enrolments", ["userid" => $user->id]);
        $service = new catalog_service();
        $service->set_active($company, [(int)$course->id], true);
        $service->set_active($company, [(int)$course->id], true);
        $this->assertEquals(1, $DB->count_records("koperedashboard_corp_course", ["companyid" => $company]));
        $service->set_active($company, [(int)$course->id], false);
        $this->assertEquals(0, $DB->get_field("koperedashboard_corp_course", "status", ["companyid" => $company]));
        $this->assertEquals($before, $DB->count_records("user_enrolments", ["userid" => $user->id]));
    }

    /**
     * Verify a delegated manager cannot discover or associate another course.
     */
    public function test_delegated_scope(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $a = $this->company("A");
        $b = $this->company("B");
        $visible = $this->getDataGenerator()->create_course();
        $outside = $this->getDataGenerator()->create_course();
        $service = new catalog_service();
        $service->set_active($a, [(int)$visible->id], true);
        $service->set_active($b, [(int)$outside->id], true);
        $actor = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        $context = context_system::instance();
        foreach ([company_access::VIEW, company_access::MANAGE_CATALOG] as $cap) {
            assign_capability($cap, CAP_ALLOW, $role, $context->id);
        }
        role_assign($role, $actor->id, $context->id);
        foreach (["view", "managecatalog"] as $permission) {
            $DB->insert_record("koperedashboard_corp_grant", (object)[
                "companyid" => $a, "userid" => $actor->id, "permission" => $permission,
                "status" => 1, "timecreated" => time(), "timemodified" => time(),
            ]);
        }
        $this->setUser($actor);
        $result = (new catalog_repository())->search($a, "", -1, 0, 0);
        $this->assertEquals(1, $result["total"]);
        $this->assertEquals($visible->id, $result["records"][0]->id);
        $this->expectException(\moodle_exception::class);
        $service->set_active($a, [(int)$outside->id], true);
    }

    /**
     * Reject the site course in a bulk mutation.
     */
    public function test_site_course_rejected(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $this->company("A");
        $this->expectException(\moodle_exception::class);
        (new catalog_service())->set_active($company, [SITEID], true);
    }

    /**
     * Verify hidden course metadata is excluded without native permission.
     */
    public function test_hidden_course_visibility(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $this->company("A");
        $course = $this->getDataGenerator()->create_course(["visible" => 0]);
        $service = new catalog_service();
        $service->set_active($company, [(int)$course->id], true);
        $actor = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        $context = context_system::instance();
        foreach ([company_access::VIEW, company_access::MANAGE_CATALOG] as $cap) {
            assign_capability($cap, CAP_ALLOW, $role, $context->id);
        }
        role_assign($role, $actor->id, $context->id);
        foreach (["view", "managecatalog"] as $permission) {
            $DB->insert_record("koperedashboard_corp_grant", (object)[
                "companyid" => $company, "userid" => $actor->id, "permission" => $permission,
                "status" => 1, "timecreated" => time(), "timemodified" => time(),
            ]);
        }
        $this->setUser($actor);
        $this->assertEquals(0, (new catalog_repository())->search($company, "", -1, 0, 0)["total"]);
        $this->expectException(\moodle_exception::class);
        $service->set_active($company, [(int)$course->id], false);
    }

    /**
     * Verify invalid bulk input does not persist a partial catalogue.
     */
    public function test_atomic_bulk(): void {
        global $DB;
        $this->resetAfterTest();
        // Exercise real delegated rollback, not PHPUnit's wrapping transaction.
        $this->preventResetByRollback();
        $this->setAdminUser();
        $company = $this->company("A");
        $course = $this->getDataGenerator()->create_course();
        try {
            (new catalog_service())->set_active($company, [(int)$course->id, 2147483647], true);
            $this->fail("Expected missing course rejection.");
        } catch (\moodle_exception $exception) {
            $this->assertSame("accessdenied", $exception->errorcode);
        }
        $this->assertFalse($DB->record_exists("koperedashboard_corp_course", ["companyid" => $company]));
    }
}
