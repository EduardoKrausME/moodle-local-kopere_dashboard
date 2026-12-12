<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Corporate class regression tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use context_system;
use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\repository\class_repository;
use koperedashboard_corporate\service\catalog_service;
use koperedashboard_corporate\service\class_group;
use koperedashboard_corporate\service\class_service;

/**
 * Verify class ownership, scope, replay and preservation of academic data.
 *
 * @covers \koperedashboard_corporate\service\class_service
 */
final class class_service_test extends advanced_testcase {
    /**
     * Create a company and associate an existing course.
     *
     * @param string $code Company code.
     * @param int $courseid Native course.
     * @return array
     */
    private function fixture(string $code, int $courseid): array {
        global $DB;
        $id = (int)$DB->insert_record("koperedashboard_corp_company", (object)[
            "name" => $code, "idnumber" => $code, "status" => 1,
            "timecreated" => time(), "timemodified" => time(),
        ]);
        (new catalog_service())->set_active($id, [$courseid], true);
        return [$id, (int)$DB->get_field("koperedashboard_corp_course", "id",
            ["companyid" => $id, "courseid" => $courseid])];
    }

    /**
     * Return valid class terms.
     *
     * @return \stdClass
     */
    private function terms(): \stdClass {
        return (object)["name" => "Morning class", "idnumber" => "ABC", "description" => "Training",
            "capacity" => 20, "timestart" => 0, "timeend" => 0, "status" => 1];
    }

    /**
     * Verify creation, replay, editing and reversible deactivation.
     */
    public function test_lifecycle_preserves_academics(): void {
        global $DB, $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->dirroot . "/group/lib.php");
        $course = $this->getDataGenerator()->create_course(["groupmode" => 0]);
        [$company, $catalog] = $this->fixture("A", (int)$course->id);
        $external = $this->getDataGenerator()->create_group(["courseid" => $course->id, "name" => "External"]);
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        groups_add_member($external->id, $user->id);
        $service = new class_service();
        $terms = $this->terms();
        $id = $service->save($company, $catalog, 0, $terms, 0);
        $this->assertSame($id, $service->save($company, $catalog, 0, $terms, 0));
        $record = (new class_repository())->get($company, $id);
        $this->assertSame("ok", (new class_group())->consistency($record, (int)$course->id));
        $terms->name = "Afternoon class";
        $service->save($company, $catalog, $id, $terms, 1);
        $terms->status = 0;
        $service->save($company, $catalog, $id, $terms, 2);
        $this->assertEquals(0, $DB->get_field("koperedashboard_corp_class", "status", ["id" => $id]));
        $this->assertTrue($DB->record_exists("groups", ["id" => $record->groupid]));
        $this->assertTrue($DB->record_exists("groups_members", ["groupid" => $external->id, "userid" => $user->id]));
        $this->assertEquals(0, $DB->count_records("groups_members", ["groupid" => $record->groupid]));
        $this->assertEquals(0, $DB->count_records("koperedashboard_corp_alloc"));
        $this->assertEquals(0, $DB->get_field("course", "groupmode", ["id" => $course->id]));
        $this->assertEquals(1, $DB->count_records("user_enrolments", ["userid" => $user->id]));
        $terms->status = 1;
        $service->save($company, $catalog, $id, $terms, 3);
        $this->assertEquals(1, $DB->get_field("koperedashboard_corp_class", "status", ["id" => $id]));
    }

    /**
     * Reject cross-company catalogue identifiers.
     */
    public function test_cross_company(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        [$a, $acatalog] = $this->fixture("A", (int)$course->id);
        [$b, $bcatalog] = $this->fixture("B", (int)$course->id);
        $this->expectException(\moodle_exception::class);
        (new class_service())->save($a, $bcatalog, 0, $this->terms(), 0);
    }

    /**
     * Detect a renamed external group and never overwrite it.
     */
    public function test_external_drift(): void {
        global $DB, $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->dirroot . "/group/lib.php");
        $course = $this->getDataGenerator()->create_course();
        [$company, $catalog] = $this->fixture("A", (int)$course->id);
        $service = new class_service();
        $terms = $this->terms();
        $id = $service->save($company, $catalog, 0, $terms, 0);
        $record = (new class_repository())->get($company, $id);
        groups_update_group((object)["id" => $record->groupid, "courseid" => $course->id,
            "name" => "External rename", "enablemessaging" => 0]);
        $this->assertSame("drift", (new class_group())->consistency($record, (int)$course->id));
        $terms->name = "Attempted overwrite";
        try {
            $service->save($company, $catalog, $id, $terms, 1);
            $this->fail("Expected external group protection.");
        } catch (\moodle_exception $exception) {
            $this->assertSame("classgroupconflict", $exception->errorcode);
        }
        $this->assertSame("External rename", $DB->get_field("groups", "name", ["id" => $record->groupid]));
    }

    /**
     * Reject native group creation when the actor lacks the course capability.
     */
    public function test_native_capability_required(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        [$company, $catalog] = $this->fixture("A", (int)$course->id);
        $actor = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        $context = context_system::instance();
        foreach ([company_access::VIEW, company_access::MANAGE_CLASSES] as $capability) {
            assign_capability($capability, CAP_ALLOW, $role, $context->id);
        }
        role_assign($role, $actor->id, $context->id);
        foreach (["view", "manageclasses"] as $permission) {
            $DB->insert_record("koperedashboard_corp_grant", (object)[
                "companyid" => $company, "userid" => $actor->id, "permission" => $permission,
                "status" => 1, "timecreated" => time(), "timemodified" => time(),
            ]);
        }
        $this->setUser($actor);
        $this->expectException(\required_capability_exception::class);
        (new class_service())->save($company, $catalog, 0, $this->terms(), 0);
    }

    /**
     * Report a deleted group and allow deactivation without recreating it.
     */
    public function test_missing_group_is_not_recreated(): void {
        global $DB, $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->dirroot . "/group/lib.php");
        $course = $this->getDataGenerator()->create_course();
        [$company, $catalog] = $this->fixture("A", (int)$course->id);
        $service = new class_service();
        $terms = $this->terms();
        $id = $service->save($company, $catalog, 0, $terms, 0);
        $record = (new class_repository())->get($company, $id);
        groups_delete_group($record->groupid);
        $this->assertSame("missing", (new class_group())->consistency($record, (int)$course->id));
        $terms->status = 0;
        $service->save($company, $catalog, $id, $terms, 1);
        $this->assertEquals(0, $DB->get_field("koperedashboard_corp_class", "status", ["id" => $id]));
        $this->assertFalse($DB->record_exists("groups", ["courseid" => $course->id]));
        $terms->status = 1;
        $this->expectException(\moodle_exception::class);
        $service->save($company, $catalog, $id, $terms, 2);
    }
}
