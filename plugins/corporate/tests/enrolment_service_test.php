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
 * @covers \koperedashboard_corporate\service\enrolment_writer
 * @covers \koperedashboard_corporate\service\enrolment_consistency
 * @covers \koperedashboard_corporate\task\reconcile_enrolments
 */
final class enrolment_service_test extends advanced_testcase {
    /**
     * Set up company, catalogue, classes and licence.
     *
     * @param bool $reusable Reuse policy.
     * @param int $quantity Lot capacity.
     * @param \stdClass|null $existingcourse Existing shared course.
     * @param string $code Company identifier.
     * @return array
     */
    private function fixture(bool $reusable = true, int $quantity = 2,
            ?\stdClass $existingcourse = null, string $code = "COMPANY"): array {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config("enrol_plugins_enabled", implode(",", array_unique(array_merge(array_keys(enrol_get_plugins(true)), ["self"]))));
        $course = $existingcourse ?? $this->getDataGenerator()->create_course();
        $company = (int)$DB->insert_record("koperedashboard_corp_company", (object)[
            "name" => $code, "idnumber" => $code, "status" => 1,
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

    /**
     * Expiration preserves both external and other-company origins and academic grades.
     */
    public function test_expiry_preserves_independent_origins(): void {
        global $DB, $CFG;
        [$company, $catalog, $a, $b, $lot, $course] = $this->fixture();
        [$other, $othercatalog, $otherclass] = $this->fixture(true, 2, $course, "OTHER");
        $userid = $this->member($company);
        (new member_service())->set_active($other, $userid, true);
        $this->getDataGenerator()->enrol_user($userid, $course->id);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$userid], "enrol"));
        $service->confirm($service->plan($other, $othercatalog, $otherclass, [$userid], "enrol"));
        $binding = $DB->get_record("koperedashboard_corp_enrol", ["companyid" => $company, "userid" => $userid],
            "*", MUST_EXIST);
        $second = $DB->get_record("koperedashboard_corp_enrol", ["companyid" => $other, "userid" => $userid],
            "*", MUST_EXIST);
        $manual = $DB->get_record_sql("SELECT ue.* FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
            WHERE ue.userid = :userid AND e.courseid = :courseid AND e.enrol = :method",
            ["userid" => $userid, "courseid" => $course->id, "method" => "manual"], MUST_EXIST);
        require_once($CFG->libdir . "/gradelib.php");
        $item = \grade_item::fetch_course_item($course->id);
        $item->update_final_grade($userid, 83, "test");
        $grade = $DB->get_record("grade_grades", ["itemid" => $item->id, "userid" => $userid], "*", MUST_EXIST);
        $DB->set_field("koperedashboard_corp_license", "validuntil", time() - 1, ["id" => $lot]);
        $checker = new enrolment_consistency();
        $this->assertSame("expired", $checker->inspect($company, $catalog, $userid));
        $writer = new \koperedashboard_corporate\service\enrolment_writer();
        $this->assertSame("suspended", $writer->reconcile((int)$binding->id));
        $this->assertSame("ok", $checker->inspect($company, $catalog, $userid));
        $this->assertSame("ok", $checker->inspect($other, $othercatalog, $userid));
        $this->assertEquals($second, $DB->get_record("koperedashboard_corp_enrol", ["id" => $second->id]));
        $this->assertEquals(ENROL_USER_ACTIVE, $DB->get_field("user_enrolments", "status", ["id" => $second->ueid]));
        $this->assertEquals(ENROL_USER_SUSPENDED, $DB->get_field("user_enrolments", "status", ["id" => $binding->ueid]));
        $this->assertEquals($manual, $DB->get_record("user_enrolments", ["id" => $manual->id]));
        $this->assertEquals($grade, $DB->get_record("grade_grades", ["id" => $grade->id]));
        $this->assertEquals(0, $DB->get_field("koperedashboard_corp_alloc", "status", ["id" => $binding->allocid]));
        $ledger = $DB->count_records("koperedashboard_corp_ledger");
        $this->assertSame("ok", $writer->reconcile((int)$binding->id));
        $this->assertSame($ledger, $DB->count_records("koperedashboard_corp_ledger"));
    }

    /**
     * An externally suspended enrolment is never automatically reactivated.
     */
    public function test_external_suspension_is_not_reactivated(): void {
        global $DB;
        [$company, $catalog, $a] = $this->fixture();
        $userid = $this->member($company);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$userid], "enrol"));
        $binding = $DB->get_record("koperedashboard_corp_enrol", ["userid" => $userid], "*", MUST_EXIST);
        $mapping = $DB->get_record("koperedashboard_corp_enrolinst", ["id" => $binding->instanceid], "*", MUST_EXIST);
        $instance = $DB->get_record("enrol", ["id" => $mapping->enrolid], "*", MUST_EXIST);
        enrol_get_plugin("self")->update_user_enrol($instance, $userid, ENROL_USER_SUSPENDED);
        $writer = new \koperedashboard_corporate\service\enrolment_writer();
        $this->assertSame("conflict", $writer->reconcile((int)$binding->id));
        $this->assertEquals($binding, $DB->get_record("koperedashboard_corp_enrol", ["id" => $binding->id]));
        $this->assertEquals(ENROL_USER_SUSPENDED, $DB->get_field("user_enrolments", "status", ["id" => $binding->ueid]));
        $this->expectException(\moodle_exception::class);
        $service->plan($company, $catalog, $a, [$userid], "enrol");
    }

    /**
     * A deleted group is reported rather than recreated.
     */
    public function test_deleted_group_is_not_recreated(): void {
        global $DB, $CFG;
        [$company, $catalog, $a, $b, $lot, $course] = $this->fixture();
        $userid = $this->member($company);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$userid], "enrol"));
        $binding = $DB->get_record("koperedashboard_corp_enrol", ["userid" => $userid], "*", MUST_EXIST);
        require_once($CFG->dirroot . "/group/lib.php");
        $groupid = $DB->get_field("koperedashboard_corp_class", "groupid", ["id" => $a]);
        groups_delete_group($groupid);
        $count = $DB->count_records("groups", ["courseid" => $course->id]);
        $DB->set_field("koperedashboard_corp_license", "validuntil", time() - 1, ["id" => $lot]);
        $writer = new \koperedashboard_corporate\service\enrolment_writer();
        $this->assertSame("conflict", $writer->reconcile((int)$binding->id));
        $this->assertSame($count, $DB->count_records("groups", ["courseid" => $course->id]));
        $this->assertEquals($binding, $DB->get_record("koperedashboard_corp_enrol", ["id" => $binding->id]));
    }

    /**
     * A frozen financial lot retains existing access even after its date.
     */
    public function test_frozen_lot_is_not_automatically_revoked(): void {
        global $DB;
        [$company, $catalog, $a, $b, $lot] = $this->fixture();
        $userid = $this->member($company);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$userid], "enrol"));
        $binding = $DB->get_record("koperedashboard_corp_enrol", ["userid" => $userid], "*", MUST_EXIST);
        $DB->update_record("koperedashboard_corp_license", (object)["id" => $lot, "status" => 0, "validuntil" => time() - 1]);
        $writer = new \koperedashboard_corporate\service\enrolment_writer();
        $this->assertSame("ok", $writer->reconcile((int)$binding->id));
        $this->assertEquals($binding, $DB->get_record("koperedashboard_corp_enrol", ["id" => $binding->id]));
        $this->assertEquals(ENROL_USER_ACTIVE, $DB->get_field("user_enrolments", "status", ["id" => $binding->ueid]));
    }

    /**
     * Expiry preserves consumption of non-reusable lots and paging advances.
     */
    public function test_bounded_expiry_reconciliation(): void {
        global $DB;
        [$company, $catalog, $a, $b, $lot] = $this->fixture(false, 2);
        $first = $this->member($company);
        $second = $this->member($company);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$first, $second], "enrol"));
        $DB->set_field("koperedashboard_corp_license", "validuntil", time() - 1, ["id" => $lot]);
        $task = new \koperedashboard_corporate\task\reconcile_enrolments();
        $one = $task->process_page(0, 1);
        $this->assertSame(["suspended" => 1], $one["counts"]);
        $this->assertGreaterThan(0, $one["cursor"]);
        $two = $task->process_page($one["cursor"], 1);
        $this->assertSame(["suspended" => 1], $two["counts"]);
        $this->assertGreaterThan($one["cursor"], $two["cursor"]);
        $this->assertSame(["cursor" => 0, "counts" => []], $task->process_page($two["cursor"], 1));
        $this->assertEquals(2, $DB->count_records("koperedashboard_corp_alloc", ["licenseid" => $lot, "status" => 2]));
        $this->assertSame(["ok" => 2], $task->process_page(0)["counts"]);
    }

    /**
     * Expiration after preview prevents a stale transfer without altering either group.
     */
    public function test_expiry_invalidates_transfer_preview(): void {
        global $DB;
        [$company, $catalog, $a, $b, $lot] = $this->fixture();
        $userid = $this->member($company);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$userid], "enrol"));
        $preview = $service->plan($company, $catalog, $b, [$userid], "transfer");
        $binding = $DB->get_record("koperedashboard_corp_enrol", ["userid" => $userid], "*", MUST_EXIST);
        $DB->set_field("koperedashboard_corp_license", "validuntil", time() - 1, ["id" => $lot]);
        try {
            $service->confirm($preview);
            $this->fail("Expired transfer should fail.");
        } catch (\moodle_exception $exception) {
            $this->assertSame("corporateenrolcapacity", $exception->errorcode);
        }
        $this->assertEquals($binding, $DB->get_record("koperedashboard_corp_enrol", ["id" => $binding->id]));
    }

    /**
     * Native deletion does not authorize recreation of an owned enrolment.
     */
    public function test_deleted_native_enrolment_is_not_recreated(): void {
        global $DB;
        [$company, $catalog, $a] = $this->fixture();
        $userid = $this->member($company);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$userid], "enrol"));
        $binding = $DB->get_record("koperedashboard_corp_enrol", ["userid" => $userid], "*", MUST_EXIST);
        $mapping = $DB->get_record("koperedashboard_corp_enrolinst", ["id" => $binding->instanceid], "*", MUST_EXIST);
        $instance = $DB->get_record("enrol", ["id" => $mapping->enrolid], "*", MUST_EXIST);
        enrol_get_plugin("self")->unenrol_user($instance, $userid);
        $writer = new \koperedashboard_corporate\service\enrolment_writer();
        $this->assertSame("conflict", $writer->reconcile((int)$binding->id));
        $this->assertFalse($DB->record_exists("user_enrolments", ["enrolid" => $instance->id, "userid" => $userid]));
        $this->assertEquals(1, $DB->count_records("koperedashboard_corp_alloc", ["userid" => $userid]));
        $this->expectException(\moodle_exception::class);
        $service->plan($company, $catalog, $a, [$userid], "enrol");
    }

    /**
     * Additional roles on the owned origin are not silently removed.
     */
    public function test_additional_owned_origin_role_is_conflict(): void {
        global $DB;
        [$company, $catalog, $a, $b, $lot, $course] = $this->fixture();
        $userid = $this->member($company);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$userid], "enrol"));
        $binding = $DB->get_record("koperedashboard_corp_enrol", ["userid" => $userid], "*", MUST_EXIST);
        $mapping = $DB->get_record("koperedashboard_corp_enrolinst", ["id" => $binding->instanceid], "*", MUST_EXIST);
        $role = $this->getDataGenerator()->create_role();
        $context = \context_course::instance($course->id);
        role_assign($role, $userid, $context->id, "enrol_self", $mapping->enrolid);
        $DB->set_field("koperedashboard_corp_license", "validuntil", time() - 1, ["id" => $lot]);
        $writer = new \koperedashboard_corporate\service\enrolment_writer();
        $this->assertSame("conflict", $writer->reconcile((int)$binding->id));
        $this->assertEquals(ENROL_USER_ACTIVE, $DB->get_field("user_enrolments", "status", ["id" => $binding->ueid]));
        $this->assertTrue($DB->record_exists("role_assignments", ["roleid" => $role, "userid" => $userid,
            "contextid" => $context->id, "component" => "enrol_self", "itemid" => $mapping->enrolid]));
    }

    /**
     * Deleting a dedicated native instance never permits its automatic replacement.
     */
    public function test_deleted_instance_is_not_recreated(): void {
        global $DB;
        [$company, $catalog, $a, $b, $lot, $course] = $this->fixture();
        $userid = $this->member($company);
        $this->getDataGenerator()->enrol_user($userid, $course->id);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$userid], "enrol"));
        $binding = $DB->get_record("koperedashboard_corp_enrol", ["userid" => $userid], "*", MUST_EXIST);
        $mapping = $DB->get_record("koperedashboard_corp_enrolinst", ["id" => $binding->instanceid], "*", MUST_EXIST);
        $instance = $DB->get_record("enrol", ["id" => $mapping->enrolid], "*", MUST_EXIST);
        enrol_get_plugin("self")->delete_instance($instance);
        $count = $DB->count_records("enrol", ["courseid" => $course->id]);
        $writer = new \koperedashboard_corporate\service\enrolment_writer();
        $this->assertSame("conflict", $writer->reconcile((int)$binding->id));
        $this->assertSame($count, $DB->count_records("enrol", ["courseid" => $course->id]));
        $this->assertEquals($mapping, $DB->get_record("koperedashboard_corp_enrolinst", ["id" => $mapping->id]));
        $this->assertEquals($binding, $DB->get_record("koperedashboard_corp_enrol", ["id" => $binding->id]));
        $this->assertTrue(is_enrolled(\context_course::instance($course->id), $userid, "", true));
        $this->expectException(\moodle_exception::class);
        $service->plan($company, $catalog, $a, [$userid], "enrol");
    }

    /**
     * An independent native cohort enrolment remains active during corporate expiry.
     */
    public function test_expiry_preserves_external_cohort(): void {
        global $DB, $CFG;
        [$company, $catalog, $a, $b, $lot, $course] = $this->fixture();
        require_once($CFG->dirroot . "/cohort/lib.php");
        require_once($CFG->dirroot . "/enrol/cohort/locallib.php");
        $userid = $this->member($company);
        set_config("enrol_plugins_enabled",
            implode(",", array_unique(array_merge(array_keys(enrol_get_plugins(true)), ["cohort"]))));
        $cohort = $this->getDataGenerator()->create_cohort();
        $roleid = $DB->get_field("role", "id", ["shortname" => "student"], MUST_EXIST);
        $instanceid = enrol_get_plugin("cohort")->add_instance($course,
            ["customint1" => $cohort->id, "roleid" => $roleid, "status" => ENROL_INSTANCE_ENABLED]);
        cohort_add_member($cohort->id, $userid);
        enrol_cohort_sync(new \null_progress_trace(), $course->id);
        $external = $DB->get_record("user_enrolments", ["enrolid" => $instanceid, "userid" => $userid], "*", MUST_EXIST);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$userid], "enrol"));
        $binding = $DB->get_record("koperedashboard_corp_enrol", ["userid" => $userid], "*", MUST_EXIST);
        $DB->set_field("koperedashboard_corp_license", "validuntil", time() - 1, ["id" => $lot]);
        $writer = new \koperedashboard_corporate\service\enrolment_writer();
        $this->assertSame("suspended", $writer->reconcile((int)$binding->id));
        $this->assertEquals($external, $DB->get_record("user_enrolments", ["id" => $external->id]));
        $this->assertTrue($DB->record_exists("cohort_members", ["cohortid" => $cohort->id, "userid" => $userid]));
        $this->assertTrue(is_enrolled(\context_course::instance($course->id), $userid, "", true));
        $this->assertEquals(ENROL_USER_SUSPENDED, $DB->get_field("user_enrolments", "status", ["id" => $binding->ueid]));
    }

    /**
     * Suspension of the sole enrolment preserves native learning history.
     */
    public function test_expiry_preserves_completion_attempt_and_submission(): void {
        global $DB, $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config("enablecompletion", 1);
        require_once($CFG->libdir . "/completionlib.php");
        $course = $this->getDataGenerator()->create_course(["enablecompletion" => 1]);
        [$company, $catalog, $a, $b, $lot] = $this->fixture(true, 2, $course);
        $userid = $this->member($company);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$userid], "enrol"));
        $binding = $DB->get_record("koperedashboard_corp_enrol", ["userid" => $userid], "*", MUST_EXIST);
        $page = $this->getDataGenerator()->create_module("page",
            ["course" => $course->id, "completion" => COMPLETION_TRACKING_MANUAL]);
        $quizgenerator = $this->getDataGenerator()->get_plugin_generator("mod_quiz");
        $quiz = $quizgenerator->create_instance(["course" => $course->id]);
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator("core_question");
        $category = $questiongenerator->create_question_category();
        $question = $questiongenerator->create_question("shortanswer", null, ["category" => $category->id]);
        quiz_add_quiz_question($question->id, $quiz, 1);
        \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        $this->assertGreaterThan(0, $DB->get_field("quiz", "sumgrades", ["id" => $quiz->id], MUST_EXIST));
        $assigngenerator = $this->getDataGenerator()->get_plugin_generator("mod_assign");
        $assignment = $assigngenerator->create_instance(["course" => $course->id, "submissiondrafts" => 0,
            "assignsubmission_onlinetext_enabled" => 1, "assignsubmission_file_enabled" => 0]);
        $this->setUser($userid);
        $completion = new \completion_info(get_course($course->id));
        $completion->update_state(get_fast_modinfo($course->id)->get_cm($page->cmid), COMPLETION_COMPLETE, $userid);
        $attempt = $quizgenerator->create_attempt($quiz->id, $userid);
        $quizgenerator->submit_responses($attempt->id, [1 => "frog"], false, true);
        $assigngenerator->create_submission(["cmid" => $assignment->cmid, "userid" => $userid,
            "onlinetext" => "Synthetic academic submission."]);
        $this->setAdminUser();
        $coursecompletion = new \completion_completion(["course" => $course->id, "userid" => $userid]);
        $coursecompletion->mark_complete();
        $conditions = ["userid" => $userid];
        $records = [
            "course_modules_completion" => $DB->get_record("course_modules_completion",
                $conditions + ["coursemoduleid" => $page->cmid], "*", MUST_EXIST),
            "course_completions" => $DB->get_record("course_completions",
                $conditions + ["course" => $course->id], "*", MUST_EXIST),
            "quiz_attempts" => $DB->get_record("quiz_attempts", ["id" => $attempt->id], "*", MUST_EXIST),
            "assign_submission" => $DB->get_record("assign_submission",
                $conditions + ["assignment" => $assignment->id], "*", MUST_EXIST),
        ];
        $text = $DB->get_record("assignsubmission_onlinetext", ["submission" => $records["assign_submission"]->id],
            "*", MUST_EXIST);
        $this->assertEquals(COMPLETION_COMPLETE, $records["course_modules_completion"]->completionstate);
        $this->assertGreaterThan(0, $records["course_completions"]->timecompleted);
        $this->assertSame("finished", $records["quiz_attempts"]->state);
        $this->assertSame("submitted", $records["assign_submission"]->status);
        $this->assertStringContainsString("Synthetic academic submission.", $text->onlinetext);
        $steps = $DB->get_records_sql("SELECT s.* FROM {question_attempt_steps} s JOIN {question_attempts} qa
            ON qa.id = s.questionattemptid WHERE qa.questionusageid = :usage ORDER BY s.id",
            ["usage" => $attempt->uniqueid]);
        $this->assertNotEmpty($steps);
        $DB->set_field("koperedashboard_corp_license", "validuntil", time() - 1, ["id" => $lot]);
        $writer = new \koperedashboard_corporate\service\enrolment_writer();
        $this->assertSame("suspended", $writer->reconcile((int)$binding->id));
        $this->assertFalse(is_enrolled(\context_course::instance($course->id), $userid, "", true));
        foreach ($records as $table => $record) {
            $this->assertEquals($record, $DB->get_record($table, ["id" => $record->id], "*", MUST_EXIST));
        }
        $this->assertEquals($text, $DB->get_record("assignsubmission_onlinetext", ["id" => $text->id]));
        $this->assertEquals($steps, $DB->get_records_sql(
            "SELECT s.* FROM {question_attempt_steps} s JOIN {question_attempts} qa
                ON qa.id = s.questionattemptid WHERE qa.questionusageid = :usage ORDER BY s.id",
            ["usage" => $attempt->uniqueid]));
    }

    /**
     * An exception after a real write rolls back native records, allocations and audit.
     */
    public function test_rollback_after_suspension_write(): void {
        global $DB;
        $this->preventResetByRollback();
        [$company, $catalog, $a] = $this->fixture();
        $userid = $this->member($company);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$userid], "enrol"));
        $binding = $DB->get_record("koperedashboard_corp_enrol", ["userid" => $userid], "*", MUST_EXIST);
        $native = $DB->get_record("user_enrolments", ["id" => $binding->ueid], "*", MUST_EXIST);
        $allocation = $DB->get_record("koperedashboard_corp_alloc", ["id" => $binding->allocid], "*", MUST_EXIST);
        $groupid = $DB->get_field("koperedashboard_corp_class", "groupid", ["id" => $a], MUST_EXIST);
        $group = $DB->get_record("groups_members", ["groupid" => $groupid, "userid" => $userid], "*", MUST_EXIST);
        $roles = $DB->get_records("role_assignments", ["userid" => $userid], "id ASC");
        $ledger = $DB->count_records("koperedashboard_corp_ledger");
        $audit = $DB->count_records("local_kopere_dashboard_audit");
        $preview = $service->plan($company, $catalog, 0, [$userid], "suspend");
        $failure = new \RuntimeException("Synthetic rollback after native writes");
        try {
            (new member_service())->locked(function() use ($preview, $binding, $failure, $DB) {
                (new \koperedashboard_corporate\service\enrolment_writer())->apply($preview, $preview["items"][0]);
                $this->assertEquals(ENROL_USER_SUSPENDED,
                    $DB->get_field("user_enrolments", "status", ["id" => $binding->ueid]));
                throw $failure;
            });
            $this->fail("Expected rollback.");
        } catch (\RuntimeException $exception) {
            $this->assertSame($failure, $exception);
        }
        $this->assertEquals($binding, $DB->get_record("koperedashboard_corp_enrol", ["id" => $binding->id]));
        $this->assertEquals($native, $DB->get_record("user_enrolments", ["id" => $native->id]));
        $this->assertEquals($allocation, $DB->get_record("koperedashboard_corp_alloc", ["id" => $allocation->id]));
        $this->assertEquals($group, $DB->get_record("groups_members", ["id" => $group->id]));
        $this->assertEquals($roles, $DB->get_records("role_assignments", ["userid" => $userid], "id ASC"));
        $this->assertSame($ledger, $DB->count_records("koperedashboard_corp_ledger"));
        $this->assertSame($audit, $DB->count_records("local_kopere_dashboard_audit"));
    }

    /**
     * A suspended global account is never reactivated by a reconciliation sweep.
     */
    public function test_global_suspension_prevents_enrolment(): void {
        global $DB;
        [$company, $catalog, $a, $b, $lot] = $this->fixture();
        $userid = $this->member($company);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$userid], "enrol"));
        $binding = $DB->get_record("koperedashboard_corp_enrol", ["userid" => $userid], "*", MUST_EXIST);
        $DB->set_field("user", "suspended", 1, ["id" => $userid]);
        $DB->set_field("koperedashboard_corp_license", "validuntil", time() - 1, ["id" => $lot]);
        $this->assertSame("restricted", (new enrolment_consistency())->inspect($company, $catalog, $userid));
        $writer = new \koperedashboard_corporate\service\enrolment_writer();
        $this->assertSame("restricted", $writer->reconcile((int)$binding->id));
        $this->assertEquals($binding, $DB->get_record("koperedashboard_corp_enrol", ["id" => $binding->id]));
        $this->assertEquals(1, $DB->get_field("user", "suspended", ["id" => $userid]));
        $this->expectException(\moodle_exception::class);
        $service->plan($company, $catalog, $a, [$userid], "enrol");
    }

    /**
     * A user without management permissions cannot inspect or confirm a captured preview.
     */
    public function test_confirmation_rechecks_actor_permissions(): void {
        global $DB;
        $this->preventResetByRollback();
        [$company, $catalog, $a] = $this->fixture();
        $userid = $this->member($company);
        $service = new enrolment_service();
        $preview = $service->plan($company, $catalog, $a, [$userid], "enrol");
        $this->setUser($userid);
        try {
            (new enrolment_consistency())->inspect($company, $catalog, $userid);
            $this->fail("Expected inspection access denial.");
        } catch (\moodle_exception $exception) {
            $this->assertSame("accessdenied", $exception->errorcode);
        }
        try {
            $service->confirm($preview);
            $this->fail("Expected confirmation access denial.");
        } catch (\moodle_exception $exception) {
            $this->assertSame("accessdenied", $exception->errorcode);
        }
        $this->assertEquals(0, $DB->count_records("koperedashboard_corp_enrol"));
        $this->assertEquals(0, $DB->count_records("koperedashboard_corp_alloc"));
    }

    /**
     * A conflicting first binding cannot prevent reconciliation of a later intact binding.
     */
    public function test_reconciliation_continues_after_conflict(): void {
        global $DB;
        [$company, $catalog, $a, $b, $lot] = $this->fixture();
        $first = $this->member($company);
        $second = $this->member($company);
        $service = new enrolment_service();
        $service->confirm($service->plan($company, $catalog, $a, [$first, $second], "enrol"));
        $binding = $DB->get_record("koperedashboard_corp_enrol", ["userid" => $first], "*", MUST_EXIST);
        $mapping = $DB->get_record("koperedashboard_corp_enrolinst", ["id" => $binding->instanceid], "*", MUST_EXIST);
        $instance = $DB->get_record("enrol", ["id" => $mapping->enrolid], "*", MUST_EXIST);
        enrol_get_plugin("self")->update_user_enrol($instance, $first, ENROL_USER_SUSPENDED);
        $DB->set_field("koperedashboard_corp_license", "validuntil", time() - 1, ["id" => $lot]);
        $task = new \koperedashboard_corporate\task\reconcile_enrolments();
        $result = $task->process_page(0);
        $this->assertSame(["cursor" => 0, "counts" => ["conflict" => 1, "suspended" => 1]], $result);
        $this->assertEquals($binding, $DB->get_record("koperedashboard_corp_enrol", ["id" => $binding->id]));
        $this->assertEquals(0, $DB->get_field("koperedashboard_corp_enrol", "status", ["userid" => $second]));
        $this->assertSame(["cursor" => 0, "counts" => ["conflict" => 1, "ok" => 1]], $task->process_page(0));
    }
}
