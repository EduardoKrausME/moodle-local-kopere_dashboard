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
 * Membership and cohort safety tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use koperedashboard_corporate\service\member_service;

/**
 * Verify membership projection and academic preservation.
 *
 * @covers \koperedashboard_corporate\service\member_service
 * @covers \koperedashboard_corporate\privacy\provider
 * @covers \koperedashboard_corporate\privacy\membership_erasure
 */
final class member_service_test extends advanced_testcase {
    /**
     * Test independent memberships and deactivation without deleting an account.
     */
    public function test_multiple_companies(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user();
        $a = $this->company("A");
        $b = $this->company("B");
        $service = new member_service();
        $service->set_active($a, (int)$user->id, true);
        $service->set_active($b, (int)$user->id, true);
        $service->set_active($a, (int)$user->id, true);
        $this->assertEquals(2, $DB->count_records("koperedashboard_corp_member", ["userid" => $user->id]));
        $service->set_active($a, (int)$user->id, false);
        $this->assertTrue($DB->record_exists("user", ["id" => $user->id, "deleted" => 0]));
        $this->assertTrue($DB->record_exists("koperedashboard_corp_member",
            ["companyid" => $b, "userid" => $user->id, "status" => 1]));
        $this->assertFalse($DB->record_exists("cohort_members", [
            "cohortid" => $DB->get_field("koperedashboard_corp_company", "cohortid", ["id" => $a]),
            "userid" => $user->id,
        ]));
    }

    /**
     * Block removal from a cohort linked to native enrolment.
     */
    public function test_enrolment_dependency_blocks_removal(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user();
        $company = $this->company("A");
        $service = new member_service();
        $service->set_active($company, (int)$user->id, true);
        $course = $this->getDataGenerator()->create_course();
        $cohort = $DB->get_field("koperedashboard_corp_company", "cohortid", ["id" => $company]);
        $roleid = $DB->get_field("role", "id", ["shortname" => "student"], MUST_EXIST);
        enrol_get_plugin("cohort")->add_instance($course, ["customint1" => $cohort, "roleid" => $roleid]);
        try {
            $service->set_active($company, (int)$user->id, false);
            $this->fail("Expected enrolment dependency protection.");
        } catch (\moodle_exception $exception) {
            $this->assertSame("cohortenrolblocked", $exception->errorcode);
        }
        $this->assertTrue($DB->record_exists("cohort_members", ["cohortid" => $cohort, "userid" => $user->id]));
        $this->assertTrue($DB->record_exists("koperedashboard_corp_member",
            ["companyid" => $company, "userid" => $user->id, "status" => 1]));
    }

    /**
     * Create company fixture.
     *
     * @param string $code Identifier.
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
     * Erasure removes owned cohort membership without touching unrelated cohorts.
     */
    public function test_privacy_owned_cohort(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . "/cohort/lib.php");
        $this->resetAfterTest();
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $company = $this->company("A");
        $service = new member_service();
        $service->set_active($company, (int)$user->id, true);
        $service->set_active($company, (int)$other->id, true);
        $cohort = $DB->get_field("koperedashboard_corp_company", "cohortid", ["id" => $company]);
        $external = $this->getDataGenerator()->create_cohort();
        cohort_add_member($external->id, $user->id);
        $context = \context_system::instance();
        $approved = new \core_privacy\local\request\approved_contextlist(
            $user, "koperedashboard_corporate", [$context->id]);
        \koperedashboard_corporate\privacy\provider::delete_data_for_user($approved);
        $this->assertFalse($DB->record_exists("cohort_members", ["cohortid" => $cohort, "userid" => $user->id]));
        $this->assertTrue($DB->record_exists("cohort_members", ["cohortid" => $cohort, "userid" => $other->id]));
        $this->assertTrue($DB->record_exists("cohort_members", ["cohortid" => $external->id, "userid" => $user->id]));
    }


    /**
     * A damaged cohort association must not reveal another company's membership counts.
     */
    public function test_differences_reject_foreign_cohort_counts(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $a = $this->company("A");
        $b = $this->company("B");
        $first = $this->getDataGenerator()->create_user();
        $second = $this->getDataGenerator()->create_user();
        $service = new member_service();
        $service->set_active($a, (int)$first->id, true);
        $service->set_active($b, (int)$second->id, true);
        $cohort = $DB->get_field("koperedashboard_corp_company", "cohortid", ["id" => $b], MUST_EXIST);
        $this->assertSame(["missing" => 0, "extra" => 0, "broken" => false], $service->differences($a));
        $DB->set_field("koperedashboard_corp_company", "cohortid", $cohort, ["id" => $a]);
        $actor = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        $context = \context_system::instance();
        foreach ([\koperedashboard_corporate\access\company_access::VIEW,
                \koperedashboard_corporate\access\company_access::MANAGE_USERS] as $capability) {
            assign_capability($capability, CAP_ALLOW, $role, $context->id);
        }
        role_assign($role, $actor->id, $context->id);
        (new \koperedashboard_corporate\service\manager_service())->save($a, (int)$actor->id, ["view", "manageusers"]);
        $this->setUser($actor);
        $this->assertSame(["missing" => 0, "extra" => 0, "broken" => true], $service->differences($a));
        $this->assertTrue($DB->record_exists("cohort_members", ["cohortid" => $cohort, "userid" => $second->id]));
        $this->expectException(\moodle_exception::class);
        $service->differences($b);
    }
}
