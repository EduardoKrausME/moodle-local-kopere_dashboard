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
 * Dashboard permission and accounting regression tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use context_system;
use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\service\dashboard_service;

/**
 * Verify operational metrics, native visibility and fresh authorization.
 *
 * @covers \koperedashboard_corporate\service\dashboard_service
 * @covers \koperedashboard_corporate\repository\dashboard_repository
 */
final class dashboard_service_test extends advanced_testcase {
    /**
     * Create a company without unrelated setup side effects.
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
     * Link a new native course.
     *
     * @param int $company Company.
     * @param int $visible Native course visibility.
     * @return int
     */
    private function link(int $company, int $visible = 1): int {
        global $DB;
        $course = $this->getDataGenerator()->create_course(["visible" => $visible]);
        return (int)$DB->insert_record("koperedashboard_corp_course", (object)[
            "companyid" => $company, "courseid" => $course->id, "status" => 1,
            "timecreated" => time(), "timemodified" => time(),
        ]);
    }

    /**
     * Create lot and accounting fixtures.
     *
     * @param int $company Company.
     * @param int $link Catalogue link.
     * @param int $quantity Finite capacity.
     * @param bool $unlimited Unlimited capacity.
     * @param bool $reusable Reuse policy.
     * @param int $until Exclusive expiry.
     * @return int
     */
    private function lot(int $company, int $link, int $quantity, bool $unlimited, bool $reusable, int $until): int {
        global $DB;
        return (int)$DB->insert_record("koperedashboard_corp_license", (object)[
            "companyid" => $company, "catalogid" => $link, "quantity" => $quantity, "unlimited" => (int)$unlimited,
            "reusable" => (int)$reusable, "validfrom" => 0, "validuntil" => $until, "status" => 1, "revision" => 1,
            "timecreated" => time(), "timemodified" => time(),
        ]);
    }

    /**
     * Insert allocation units with a specific accounting status.
     *
     * @param int $lot Lot.
     * @param int $units Units.
     * @param int $status Allocation status.
     */
    private function units(int $lot, int $units, int $status): void {
        global $DB;
        $DB->insert_record("koperedashboard_corp_alloc", (object)[
            "licenseid" => $lot, "units" => $units, "status" => $status, "requestkey" => bin2hex(random_bytes(32)),
            "timecreated" => time(), "timemodified" => time(),
        ]);
    }

    /**
     * Check finite, unlimited, expired and non-reusable accounting.
     */
    public function test_accounting_and_filters(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $this->company("A");
        $link = $this->link($company);
        $other = $this->link($company);
        $now = time();
        $finite = $this->lot($company, $link, 10, false, true, $now + DAYSECS);
        $this->units($finite, 3, 1);
        $this->units($finite, 2, 0);
        $nonreuse = $this->lot($company, $link, 5, false, false, 0);
        $this->units($nonreuse, 2, 0);
        $unlimited = $this->lot($company, $link, 0, true, true, 0);
        $this->units($unlimited, 7, 1);
        $expired = $this->lot($company, $link, 100, false, true, $now - 1);
        $this->units($expired, 6, 1);
        $this->lot($company, $other, 500, false, true, 0);
        $foreign = $this->company("B");
        $this->lot($foreign, $this->link($foreign), 900, false, true, 0);
        $service = new dashboard_service();
        $result = $service->snapshot($company, $link, 7);
        $this->assertSame(1, $result["catalogue"]);
        $this->assertSame(15, $result["licences"]["finitecapacity"]);
        $this->assertSame(5, $result["licences"]["finiteused"]);
        $this->assertSame(10, $result["licences"]["available"]);
        $this->assertSame(1, $result["licences"]["unlimited"]);
        $this->assertSame(7, $result["licences"]["unlimitedused"]);
        $this->assertSame(6, $result["licences"]["unavailableused"]);
        $this->assertSame(1, $result["licences"]["expiring"]);
        $this->assertSame(515, $service->snapshot($company)["licences"]["finitecapacity"]);
    }

    /**
     * Verify hidden courses, other companies and revoked operations do not leak totals.
     */
    public function test_scope_and_revocation(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $this->company("A");
        $other = $this->company("B");
        $visible = $this->link($company);
        $hidden = $this->link($company, 0);
        $this->lot($company, $visible, 10, false, true, 0);
        $this->lot($company, $hidden, 999, false, true, 0);
        $actor = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        $context = context_system::instance();
        foreach ([company_access::VIEW, company_access::MANAGE_LICENSES] as $capability) {
            assign_capability($capability, CAP_ALLOW, $role, $context->id);
        }
        role_assign($role, $actor->id, $context->id);
        foreach (["view", "managelicenses"] as $permission) {
            $DB->insert_record("koperedashboard_corp_grant", (object)[
                "companyid" => $company, "userid" => $actor->id, "permission" => $permission, "status" => 1,
                "timecreated" => time(), "timemodified" => time(),
            ]);
        }
        $this->setUser($actor);
        $service = new dashboard_service();
        $result = $service->snapshot($company);
        $this->assertSame(10, $result["licences"]["finitecapacity"]);
        $this->assertArrayNotHasKey($hidden, $result["courses"]);
        $this->assertArrayNotHasKey("members", $result);
        $this->assertArrayNotHasKey("enrolments", $result);
        foreach ([$other, $company] as $attempt) {
            try {
                $service->snapshot($attempt, $hidden);
                $this->fail("Expected scope rejection.");
            } catch (\moodle_exception $exception) {
                $this->assertSame("accessdenied", $exception->errorcode);
            }
        }
        $DB->set_field("koperedashboard_corp_grant", "status", 0,
            ["companyid" => $company, "userid" => $actor->id, "permission" => "managelicenses"]);
        $result = $service->snapshot($company);
        $this->assertArrayNotHasKey("licences", $result);
        $this->assertSame([], $result["courses"]);
    }

    /**
     * Check live balances and empty states without shared cache.
     */
    public function test_empty_and_live_updates(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $this->company("A");
        $service = new dashboard_service();
        $empty = $service->snapshot($company);
        $this->assertSame(0, $empty["members"]);
        $this->assertSame(0, $empty["catalogue"]);
        $this->assertSame(0, $empty["licences"]["available"]);
        $this->assertSame(0, $empty["checked"]);
        $link = $this->link($company);
        $lot = $this->lot($company, $link, 10, false, true, 0);
        $this->assertSame(10, $service->snapshot($company)["licences"]["available"]);
        $this->units($lot, 4, 1);
        $this->assertSame(6, $service->snapshot($company)["licences"]["available"]);
        $DB->set_field("koperedashboard_corp_company", "status", 0, ["id" => $company]);
        $this->assertSame(0, $service->snapshot($company)["licences"]["available"]);
    }

    /**
     * Bound movement results even when the ledger contains many entries.
     */
    public function test_bounded_recent_movements(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $this->company("A");
        $link = $this->link($company);
        $lot = $this->lot($company, $link, 10, false, true, 0);
        for ($i = 0; $i < 20; $i++) {
            $key = bin2hex(random_bytes(32));
            $DB->insert_record("koperedashboard_corp_ledger", (object)[
                "companyid" => $company, "licenseid" => $lot, "requestkey" => $key,
                "fingerprint" => hash("sha256", $key), "action" => "created", "timecreated" => 100 + $i,
            ]);
        }
        $result = (new dashboard_service())->snapshot($company);
        $this->assertCount(10, $result["movements"]);
        $this->assertEquals(119, $result["movements"][0]->timecreated);
        $this->assertEquals(110, $result["movements"][9]->timecreated);
    }
}
