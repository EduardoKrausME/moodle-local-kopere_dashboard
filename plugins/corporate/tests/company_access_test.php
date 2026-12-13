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
 * Corporate scope and authorization tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use context_system;
use koperedashboard_corporate\access\company_access;

/**
 * Corporate scope tests.
 *
 * @covers \koperedashboard_corporate\access\company_access
 */
final class company_access_test extends advanced_testcase {
    /**
     * Test that native capability alone does not authorize a company.
     */
    public function test_company_isolation(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $context = context_system::instance();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability(company_access::VIEW, CAP_ALLOW, $roleid, $context->id);
        role_assign($roleid, $user->id, $context->id);
        $a = $this->create_company("a");
        $b = $this->create_company("b");
        $this->setUser($user);
        $access = new company_access();
        $this->assertTrue($access->can_view());
        $this->assertFalse($access->can_access($a));
        $this->add_grant($a, $user->id);
        $this->assertTrue($access->can_access($a));
        $this->assertFalse($access->can_access($b));
        $this->assertFalse($access->can_access(0));
        $this->assertFalse($access->can_manage($a, "managecompanies"));
        $this->assertFalse(has_capability("local/kopere_dashboard:view", $context));
        $this->assertSame([$a], $access->get_allowed_company_ids());
        $memberid = $DB->insert_record("koperedashboard_corp_member", (object)[
            "companyid" => $b, "userid" => $user->id, "status" => 1,
            "timecreated" => time(), "timemodified" => time(),
        ]);
        $this->assertFalse($access->can_access_resource($a, "member", $memberid));
        $this->assertFalse($access->can_access_resource($b, "member", $memberid));
        $this->add_grant($b, $user->id);
        $this->assertTrue($access->can_access_resource($b, "member", $memberid));
        $this->assertFalse($access->can_access_resource($b, "grant", $memberid));
        $this->assertEqualsCanonicalizing([$a, $b], $access->get_allowed_company_ids());
        $DB->set_field("koperedashboard_corp_company", "status", 0, ["id" => $a]);
        $this->assertFalse($access->can_access($a));
        $DB->set_field("koperedashboard_corp_grant", "status", 0, ["companyid" => $b, "userid" => $user->id]);
        $this->assertSame([], $access->get_allowed_company_ids());
        $this->expectException(\moodle_exception::class);
        $access->require_access($a);
    }

    /**
     * Test that disabled modules and suspended users are denied.
     */
    public function test_disabled_and_suspended(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        $context = context_system::instance();
        assign_capability(company_access::VIEW, CAP_ALLOW, $roleid, $context->id);
        role_assign($roleid, $user->id, $context->id);
        $id = $this->create_company("a");
        $this->add_grant($id, $user->id);
        $this->setUser($user);
        $access = new company_access();
        $this->assertTrue($access->can_access($id));
        set_config("enabled", 0, "koperedashboard_corporate");
        $this->assertFalse($access->can_access($id));
        set_config("enabled", 1, "koperedashboard_corporate");
        $DB->set_field("user", "suspended", 1, ["id" => $user->id]);
        $this->assertFalse($access->can_access($id));
    }

    /**
     * Test explicit global administration without granting Dashboard global access.
     */
    public function test_global_corporate_manager(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        $context = context_system::instance();
        assign_capability(company_access::VIEW, CAP_ALLOW, $roleid, $context->id);
        assign_capability(company_access::MANAGE_ALL, CAP_ALLOW, $roleid, $context->id);
        role_assign($roleid, $user->id, $context->id);
        $id = $this->create_company("inactive");
        $DB->set_field("koperedashboard_corp_company", "status", 0, ["id" => $id]);
        $this->setUser($user);
        $access = new company_access();
        $this->assertTrue($access->is_global_manager());
        $this->assertTrue($access->can_access($id));
        $this->assertFalse(has_capability("local/kopere_dashboard:view", $context));
        $this->assertFalse($access->can_manage($id, "managecompanies"));
    }

    /**
     * Insert a company fixture.
     *
     * @param string $name Company name.
     * @return int
     */
    private function create_company(string $name): int {
        global $DB;
        return $DB->insert_record("koperedashboard_corp_company", (object)[
            "name" => $name, "idnumber" => $name, "status" => 1,
            "timecreated" => time(), "timemodified" => time(),
        ]);
    }

    /**
     * Insert a grant fixture.
     *
     * @param int $companyid Company identifier.
     * @param int $userid User identifier.
     */
    private function add_grant(int $companyid, int $userid): void {
        global $DB;
        $DB->insert_record("koperedashboard_corp_grant", (object)[
            "companyid" => $companyid, "userid" => $userid, "permission" => "view",
            "status" => 1, "timecreated" => time(), "timemodified" => time(),
        ]);
    }
}
