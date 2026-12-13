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
 * Licence transaction regression tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use context_system;
use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\repository\license_repository;
use koperedashboard_corporate\service\catalog_service;
use koperedashboard_corporate\service\license_service;

/**
 * Verify replay, lost updates, capacity and company isolation.
 *
 * @covers \koperedashboard_corporate\service\license_service
 */
final class license_service_test extends advanced_testcase {
    /**
     * Prepare a company and linked native course.
     *
     * @param string $code Company code.
     * @return array
     */
    private function fixture(string $code): array {
        global $DB;
        $companyid = (int)$DB->insert_record("koperedashboard_corp_company", (object)[
            "name" => $code, "idnumber" => $code, "status" => 1,
            "timecreated" => time(), "timemodified" => time(),
        ]);
        $course = $this->getDataGenerator()->create_course();
        (new catalog_service())->set_active($companyid, [(int)$course->id], true);
        $catalogid = (int)$DB->get_field("koperedashboard_corp_course", "id",
            ["companyid" => $companyid, "courseid" => $course->id]);
        return [$companyid, $catalogid];
    }

    /**
     * Return finite, reusable lot terms.
     *
     * @param int $quantity Capacity.
     * @return \stdClass
     */
    private function terms(int $quantity): \stdClass {
        return (object)["quantity" => $quantity, "unlimited" => 0, "reusable" => 1,
            "validfrom" => 0, "validuntil" => 0, "status" => 1];
    }

    /**
     * Replay one operation and create a separate complementary lot.
     */
    public function test_replay_and_complement(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$company, $catalog] = $this->fixture("A");
        $service = new license_service();
        $key = bin2hex(random_bytes(32));
        $id = $service->save($company, $catalog, 0, $this->terms(10), $key, 0);
        $this->assertSame($id, $service->save($company, $catalog, 0, $this->terms(10), $key, 0));
        $other = $service->save($company, $catalog, 0, $this->terms(5), bin2hex(random_bytes(32)), 0);
        $this->assertNotSame($id, $other);
        $this->assertEquals(2, $DB->count_records("koperedashboard_corp_ledger", ["companyid" => $company]));
        $this->assertEquals(0, $DB->count_records("koperedashboard_corp_alloc"));
    }

    /**
     * Simulate two writers with the same original revision.
     */
    public function test_stale_revision(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$company, $catalog] = $this->fixture("A");
        $service = new license_service();
        $id = $service->save($company, $catalog, 0, $this->terms(10), bin2hex(random_bytes(32)), 0);
        $service->save($company, $catalog, $id, $this->terms(12), bin2hex(random_bytes(32)), 1);
        $this->expectException(\moodle_exception::class);
        $service->save($company, $catalog, $id, $this->terms(15), bin2hex(random_bytes(32)), 1);
    }

    /**
     * Reject reducing quantity below recorded commitments.
     */
    public function test_capacity_protection(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$company, $catalog] = $this->fixture("A");
        $service = new license_service();
        $id = $service->save($company, $catalog, 0, $this->terms(10), bin2hex(random_bytes(32)), 0);
        $DB->insert_record("koperedashboard_corp_alloc", (object)[
            "licenseid" => $id, "requestkey" => bin2hex(random_bytes(32)), "units" => 7,
            "status" => 1, "timecreated" => time(), "timemodified" => time(),
        ]);
        $this->assertSame(3, (new license_repository())->balance($company, $id, time())["available"]);
        $this->expectException(\moodle_exception::class);
        $service->save($company, $catalog, $id, $this->terms(6), bin2hex(random_bytes(32)), 1);
    }

    /**
     * Deny contractual changes by a delegated manager.
     */
    public function test_delegated_cannot_grant(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$company, $catalog] = $this->fixture("A");
        $id = (new license_service())->save($company, $catalog, 0, $this->terms(10), bin2hex(random_bytes(32)), 0);
        $actor = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        $context = context_system::instance();
        foreach ([company_access::VIEW, company_access::MANAGE_LICENSES] as $capability) {
            assign_capability($capability, CAP_ALLOW, $role, $context->id);
        }
        role_assign($role, $actor->id, $context->id);
        foreach (["view", "managelicenses"] as $permission) {
            $DB->insert_record("koperedashboard_corp_grant", (object)[
                "companyid" => $company, "userid" => $actor->id, "permission" => $permission,
                "status" => 1, "timecreated" => time(), "timemodified" => time(),
            ]);
        }
        $this->setUser($actor);
        $this->assertEquals($id, (new license_repository())->get($company, $id)->id);
        $this->expectException(\moodle_exception::class);
        (new license_service())->save($company, $catalog, $id, $this->terms(100), bin2hex(random_bytes(32)), 1);
    }

    /**
     * Reject a catalogue link from another company even for a global administrator.
     */
    public function test_cross_company_link(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$a, $unused] = $this->fixture("A");
        [$b, $catalog] = $this->fixture("B");
        $this->expectException(\moodle_exception::class);
        (new license_service())->save($a, $catalog, 0, $this->terms(10), bin2hex(random_bytes(32)), 0);
    }
}
