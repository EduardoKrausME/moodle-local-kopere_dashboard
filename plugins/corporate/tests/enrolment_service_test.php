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
 * Corporate enrolment lifecycle and isolation tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use koperedashboard_corporate\service\catalog_service;
use koperedashboard_corporate\service\class_service;
use koperedashboard_corporate\service\enrolment_consistency;
use koperedashboard_corporate\service\enrolment_service;
use koperedashboard_corporate\service\license_service;
use koperedashboard_corporate\service\member_service;

/**
 * Verify allocation, native enrolment ownership and preservation.
 *
 * @covers \koperedashboard_corporate\service\enrolment_service
 * @covers \koperedashboard_corporate\access\operational_access
 * @covers \koperedashboard_corporate\repository\enrolment_repository
 * @covers \koperedashboard_corporate\service\dashboard_service
 * @covers \koperedashboard_corporate\service\enrolment_instance
 */
final class enrolment_service_test extends advanced_testcase {
    /**
     * Set up company, catalogue, classes and licence.
     *
     * @param bool $reusable Reuse policy.
     * @param int $quantity Lot capacity.
     * @return array
     */
    private function fixture(bool $reusable = true, int $quantity = 2): array {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config("enrol_plugins_enabled", implode(",", array_unique(array_merge(array_keys(enrol_get_plugins(true)), ["self"]))));
        $course = $this->getDataGenerator()->create_course();
        $company = (int)$DB->insert_record("koperedashboard_corp_company", (object)[
            "name" => "Company", "idnumber" => "COMPANY", "status" => 1,
            "timecreated" => time(), "timemodified" => time(),
        ]);
        (new catalog_service())->set_active($company, [(int)$course->id], true);
        $catalog = (int)$DB->get_field("koperedashboard_corp_course", "id",
            ["companyid" => $company, "courseid" => $course->id]);
        $classes = new class_service();
        $terms = (object)["name" => "Class A", "idnumber" => "A", "description" => "",
            "capacity" => 10, "timestart" => 0, "timeend" => 0, "status" => 1];
        $a = $classes->save($company, $catalog, 0, $terms, 0);
        $terms->name = "Class B";
        $terms->idnumber = "B";
        $b = $classes->save($company, $catalog, 0, $terms, 0);
        $lot = (new license_service())->save($company, $catalog, 0, (object)[
            "quantity" => $quantity, "unlimited" => 0, "reusable" => (int)$reusable,
            "validfrom" => 0, "validuntil" => 0, "status" => 1,
        ], bin2hex(random_bytes(32)), 0);
        return [$company, $catalog, $a, $b, $lot, $course];
    }

    /**
     * Associate a new Moodle user.
     *
     * @param int $company Company.
     * @return int
     */
    private function member(int $company): int {
        $user = $this->getDataGenerator()->create_user();
        (new member_service())->set_active($company, (int)$user->id, true);
        return (int)$user->id;
    }

    /**
     * Verify transfer, suspension and reusable licence preservation.
     */
    public function test_lifecycle_preserves_external_enrolment(): void {
        global $DB;
        [$company, $catalog, $a, $b, $lot, $course] = $this->fixture();
        $userid = $this->member($company);
        $this->getDataGenerator()->enrol_user($userid, $course->id);
        $external = $DB->get_record_sql("SELECT ue.* FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
            WHERE ue.userid = :userid AND e.courseid = :courseid AND e.enrol = :method",
            ["userid" => $userid, "courseid" => $course->id, "method" => "manual"], MUST_EXIST);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$userid], "enrol"));
        $binding = $DB->get_record("koperedashboard_corp_enrol", ["userid" => $userid], "*", MUST_EXIST);
        $mapping = $DB->get_record("koperedashboard_corp_enrolinst", ["id" => $binding->instanceid], "*", MUST_EXIST);
        $ownedrole = ["userid" => $userid, "roleid" => $mapping->roleid,
            "contextid" => \context_course::instance($course->id)->id, "component" => "enrol_self",
            "itemid" => $mapping->enrolid];
        $this->assertTrue($DB->record_exists("role_assignments", $ownedrole));
        $service->confirm($service->plan($company, $catalog, $b, [$userid], "transfer"));
        $after = $DB->get_record("koperedashboard_corp_enrol", ["id" => $binding->id], "*", MUST_EXIST);
        $this->assertEquals($binding->allocid, $after->allocid);
        $this->assertEquals($binding->ueid, $after->ueid);
        $service->confirm($service->plan($company, $catalog, 0, [$userid], "suspend"));
        $this->assertEquals(ENROL_USER_ACTIVE, $DB->get_field("user_enrolments", "status", ["id" => $external->id]));
        $this->assertEquals(ENROL_USER_SUSPENDED, $DB->get_field("user_enrolments", "status", ["id" => $binding->ueid]));
        $this->assertEquals(0, $DB->get_field("koperedashboard_corp_alloc", "status", ["id" => $binding->allocid]));
        $this->assertTrue(is_enrolled(\context_course::instance($course->id), $userid, "", true));
        $this->assertFalse($DB->record_exists("role_assignments", $ownedrole));
        $this->assertTrue($DB->record_exists("role_assignments", [
            "userid" => $userid, "contextid" => $ownedrole["contextid"], "roleid" => $mapping->roleid,
            "component" => "", "itemid" => 0,
        ]));
        $service->confirm($service->plan($company, $catalog, $a, [$userid], "enrol"));
        $this->assertTrue($DB->record_exists("role_assignments", $ownedrole));
    }

    /**
     * Reject a stale competing preview of the last licence.
     */
    public function test_stale_preview_and_capacity(): void {
        global $DB;
        [$company, $catalog, $a] = $this->fixture(true, 1);
        $first = $this->member($company);
        $second = $this->member($company);
        $service = new enrolment_service();
        $one = $service->plan($company, $catalog, $a, [$first], "enrol");
        $two = $service->plan($company, $catalog, $a, [$second], "enrol");
        $service->confirm($one);
        try {
            $service->confirm($two);
            $this->fail("Expected stale preview rejection.");
        } catch (\moodle_exception $exception) {
            $this->assertSame("corporateenrolcapacity", $exception->errorcode);
        }
        $this->assertEquals(1, $DB->count_records("koperedashboard_corp_alloc"));
        $this->assertFalse($DB->record_exists("koperedashboard_corp_enrol", ["userid" => $second]));
    }

    /**
     * Preserve a non-reusable unit during suspension and resumption.
     */
    public function test_nonreusable_resume(): void {
        global $DB;
        [$company, $catalog, $a] = $this->fixture(false, 1);
        $userid = $this->member($company);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$userid], "enrol"));
        $service->confirm($service->plan($company, $catalog, 0, [$userid], "suspend"));
        $this->assertEquals(2, $DB->get_field("koperedashboard_corp_alloc", "status", ["userid" => $userid]));
        $service->confirm($service->plan($company, $catalog, $a, [$userid], "enrol"));
        $this->assertEquals(1, $DB->count_records("koperedashboard_corp_alloc", ["userid" => $userid]));
        $this->assertEquals(1, $DB->get_field("koperedashboard_corp_alloc", "status", ["userid" => $userid]));
    }

    /**
     * Repair only a missing group link without consuming a second unit.
     */
    public function test_repair_missing_group(): void {
        global $DB, $CFG;
        [$company, $catalog, $a] = $this->fixture();
        $userid = $this->member($company);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$userid], "enrol"));
        require_once($CFG->dirroot . "/group/lib.php");
        $groupid = $DB->get_field("koperedashboard_corp_class", "groupid", ["id" => $a]);
        groups_remove_member($groupid, $userid);
        $checker = new enrolment_consistency();
        $this->assertSame("missing", $checker->inspect($company, $catalog, $userid));
        $service->confirm($service->plan($company, $catalog, 0, [$userid], "repair"));
        $this->assertSame("ok", $checker->inspect($company, $catalog, $userid));
        $this->assertEquals(1, $DB->count_records("koperedashboard_corp_alloc", ["userid" => $userid]));
    }

    /**
     * Reject accounts outside the company before making any writes.
     */
    public function test_member_scope_and_atomic_preview(): void {
        global $DB;
        [$company, $catalog, $a] = $this->fixture();
        $member = $this->member($company);
        $outside = $this->getDataGenerator()->create_user();
        try {
            (new enrolment_service())->plan($company, $catalog, $a, [$member, (int)$outside->id], "enrol");
            $this->fail("Expected company scope rejection.");
        } catch (\moodle_exception $exception) {
            $this->assertSame("accessdenied", $exception->errorcode);
        }
        $this->assertEquals(0, $DB->count_records("koperedashboard_corp_alloc"));
        $this->assertEquals(0, $DB->count_records("koperedashboard_corp_enrolinst"));
    }

    /**
     * Group-restricted managers cannot read whole-course totals or mutate enrolments.
     */
    public function test_native_group_scope(): void {
        global $DB;
        [$company, $catalog, $a, $b, $lot, $course] = $this->fixture();
        $student = $this->member($company);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$student], "enrol"));
        $actor = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        $system = \context_system::instance();
        $context = \context_course::instance($course->id);
        $caps = [
            \koperedashboard_corporate\access\company_access::VIEW,
            \koperedashboard_corporate\access\company_access::MANAGE_ENROLMENTS,
            \koperedashboard_corporate\access\company_access::MANAGE_CLASSES,
            "moodle/course:view", "moodle/category:viewcourselist", "moodle/course:managegroups",
            "moodle/course:viewparticipants", "moodle/user:viewdetails", "moodle/site:accessallgroups",
        ];
        foreach ($caps as $capability) {
            assign_capability($capability, CAP_ALLOW, $role, $system->id);
        }
        assign_capability("moodle/site:accessallgroups", CAP_PROHIBIT, $role, $context->id);
        role_assign($role, $actor->id, $system->id);
        foreach (["view", "manageenrolments", "manageclasses"] as $permission) {
            $DB->insert_record("koperedashboard_corp_grant", (object)["companyid" => $company,
                "userid" => $actor->id, "permission" => $permission, "status" => 1,
                "timecreated" => time(), "timemodified" => time()]);
        }
        $this->setUser($actor);
        $repo = new \koperedashboard_corporate\repository\enrolment_repository();
        $this->assertFalse(\koperedashboard_corporate\access\operational_access::allowed(
            (int)$course->id, "manageenrolments"));
        $this->assertSame([], $repo->courses($company));
        $snapshot = (new \koperedashboard_corporate\service\dashboard_service())->snapshot($company);
        $this->assertArrayNotHasKey("classes", $snapshot);
        $this->assertArrayNotHasKey("enrolments", $snapshot);
        $this->assertArrayNotHasKey("checktotal", $snapshot);
        $this->expectException(\moodle_exception::class);
        $service->plan($company, $catalog, $b, [$student], "transfer");
    }

    /**
     * A suspended binding with an externally reintroduced owned role must fail closed.
     */
    public function test_suspended_role_drift(): void {
        global $DB;
        [$company, $catalog, $a, $b, $lot, $course] = $this->fixture();
        $student = $this->member($company);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$student], "enrol"));
        $service->confirm($service->plan($company, $catalog, 0, [$student], "suspend"));
        $mapping = $DB->get_record("koperedashboard_corp_enrolinst", ["catalogid" => $catalog], "*", MUST_EXIST);
        role_assign($mapping->roleid, $student, \context_course::instance($course->id)->id,
            "enrol_self", $mapping->enrolid);
        $this->expectException(\moodle_exception::class);
        $service->plan($company, $catalog, $a, [$student], "enrol");
    }
}
