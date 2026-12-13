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
 * Academic progress scope and grade visibility tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\repository\progress_repository;
use koperedashboard_corporate\service\class_service;
use koperedashboard_corporate\service\enrolment_service;
use koperedashboard_corporate\service\license_service;
use koperedashboard_corporate\service\member_service;
use koperedashboard_corporate\service\progress_service;

/**
 * Verify read-only academic reporting and native visibility.
 *
 * @covers \koperedashboard_corporate\service\inactivity
 * @covers \koperedashboard_corporate\service\progress_service
 * @covers \koperedashboard_corporate\service\academic_grade
 * @covers \koperedashboard_corporate\service\completion_visibility
 * @covers \koperedashboard_corporate\repository\progress_repository
 */
final class progress_service_test extends advanced_testcase {
    /**
     * Prepare an owned enrolment through the existing corporate services.
     *
     * @param bool $completion Enable course completion.
     * @return array
     */
    private function fixture(bool $completion = true): array {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config("enablecompletion", 1);
        set_config("enrol_plugins_enabled", implode(",", array_unique(array_merge(array_keys(enrol_get_plugins(true)), ["self"]))));
        $course = $this->getDataGenerator()->create_course(["enablecompletion" => (int)$completion]);
        $company = (int)$DB->insert_record("koperedashboard_corp_company", (object)[
            "name" => "Company", "idnumber" => "ACADEMIC", "status" => 1,
            "timecreated" => time(), "timemodified" => time(),
        ]);
        $catalog = (int)$DB->insert_record("koperedashboard_corp_course", (object)[
            "companyid" => $company, "courseid" => $course->id, "status" => 1,
            "timecreated" => time(), "timemodified" => time(),
        ]);
        $class = (new class_service())->save($company, $catalog, 0, (object)[
            "name" => "Class", "idnumber" => "A", "description" => "", "capacity" => 30,
            "timestart" => 0, "timeend" => 0, "status" => 1,
        ], 0);
        (new license_service())->save($company, $catalog, 0, (object)[
            "quantity" => 30, "unlimited" => 0, "reusable" => 1, "validfrom" => 0, "validuntil" => 0, "status" => 1,
        ], bin2hex(random_bytes(32)), 0);
        $user = $this->getDataGenerator()->create_user();
        (new member_service())->set_active($company, (int)$user->id, true);
        $enrol = new enrolment_service();
        $enrol->confirm($enrol->plan($company, $catalog, $class, [(int)$user->id], "enrol"));
        return [$company, $catalog, $class, $course, $user];
    }

    /**
     * Zero completion and unavailable completion have different meanings.
     */
    public function test_zero_and_disabled_completion(): void {
        global $DB, $CFG;
        require_once($CFG->libdir . "/completionlib.php");
        [$company, $catalog, $class, $course, $user] = $this->fixture();
        $page = $this->getDataGenerator()->create_module("page",
            ["course" => $course->id, "completion" => COMPLETION_TRACKING_MANUAL]);
        $service = new progress_service();
        $row = $service->individual($company, $catalog, (int)$user->id);
        $this->assertSame(0, $row["progress"]);
        $this->assertSame(1, $row["pending"]);
        $completion = new \completion_info(get_course($course->id));
        $completion->update_state(get_fast_modinfo($course->id)->get_cm($page->cmid), COMPLETION_COMPLETE, $user->id);
        $row = $service->individual($company, $catalog, (int)$user->id);
        $this->assertSame(100, $row["progress"]);
        $this->assertNull($row["coursecomplete"]);
        $DB->set_field("course", "enablecompletion", 0, ["id" => $course->id]);
        $this->assertNull($service->individual($company, $catalog, (int)$user->id)["progress"]);
    }

    /**
     * Hidden or unavailable modules are excluded even from the denominator.
     */
    public function test_hidden_activity_and_empty_filter(): void {
        global $CFG;
        require_once($CFG->libdir . "/completionlib.php");
        [$company, $catalog, $class, $course, $user] = $this->fixture();
        $this->getDataGenerator()->create_module("page",
            ["course" => $course->id, "completion" => COMPLETION_TRACKING_MANUAL, "visible" => 0]);
        $service = new progress_service();
        $row = $service->individual($company, $catalog, (int)$user->id);
        $this->assertNull($row["progress"]);
        $this->assertSame([], $row["activities"]);
        $page = $service->page($company, $catalog, $class, "no matching participant", 0, 30);
        $this->assertSame(0, $page["total"]);
        $this->assertNull($page["summary"]["average"]);
    }

    /**
     * External enrolment alone and suspended company accounts are excluded.
     */
    public function test_scope_and_suspended_account(): void {
        global $DB;
        [$company, $catalog, $class, $course, $user] = $this->fixture();
        $external = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($external->id, $course->id);
        $repo = new progress_repository();
        $this->assertSame(1, $repo->participants($company, $catalog, $class, "", 0)["total"]);
        $this->assertSame(0, $repo->participants($company, $catalog, 0, "", 0, (int)$external->id)["total"]);
        $DB->set_field("user", "suspended", 1, ["id" => $user->id]);
        $this->assertSame(0, $repo->participants($company, $catalog, 0, "", 0)["total"]);
        $this->expectException(\moodle_exception::class);
        (new progress_service())->individual($company, $catalog, (int)$external->id);
    }

    /**
     * Corporate permission without native reporting permission cannot disclose academic data.
     */
    public function test_native_permission_required(): void {
        global $DB;
        [$company, $catalog] = $this->fixture();
        $actor = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        $context = \context_system::instance();
        foreach ([company_access::VIEW, company_access::VIEW_PROGRESS] as $capability) {
            assign_capability($capability, CAP_ALLOW, $role, $context->id);
        }
        role_assign($role, $actor->id, $context->id);
        foreach (["view", "viewprogress"] as $permission) {
            $DB->insert_record("koperedashboard_corp_grant", (object)[
                "companyid" => $company, "userid" => $actor->id, "permission" => $permission,
                "status" => 1, "timecreated" => time(), "timemodified" => time(),
            ]);
        }
        $this->setUser($actor);
        $this->assertSame([], (new progress_repository())->courses($company));
        $this->expectException(\moodle_exception::class);
        (new progress_service())->page($company, $catalog, 0, "", 0, 30);
    }

    /**
     * Grade zero is available; hidden grades and totals are not displayed.
     */
    public function test_zero_and_hidden_grade(): void {
        global $CFG;
        require_once($CFG->libdir . "/gradelib.php");
        [$company, $catalog, $class, $course, $user] = $this->fixture();
        $assign = $this->getDataGenerator()->create_module("assign", ["course" => $course->id, "grade" => 100]);
        grade_update("mod/assign", $course->id, "mod", "assign", $assign->id, 0,
            ["userid" => $user->id, "rawgrade" => 0]);
        grade_regrade_final_grades($course->id);
        $service = new progress_service();
        $row = $service->individual($company, $catalog, (int)$user->id);
        $this->assertCount(1, $row["grades"]);
        $this->assertTrue($row["grades"][0]["available"]);
        $item = \grade_item::fetch(["courseid" => $course->id, "itemtype" => "mod",
            "itemmodule" => "assign", "iteminstance" => $assign->id, "itemnumber" => 0]);
        $item->set_hidden(1);
        $this->assertSame([], $service->individual($company, $catalog, (int)$user->id)["grades"]);
    }

    /**
     * Consolidation counts the selected records rather than the current page.
     */
    public function test_consolidated_scope(): void {
        [$company, $catalog, $class] = $this->fixture();
        $service = new progress_service();
        $result = $service->consolidated($company, $catalog, $class, "", 30);
        $this->assertFalse($result["limited"]);
        $this->assertSame(1, $result["total"]);
        $this->assertSame(1, $service->consolidated($company, 0, 0, "", 30)["total"]);
        $this->assertSame(0, $service->consolidated($company, 0, 0, "not found", 30)["total"]);
    }

    /**
     * Hidden grade-dependent completion cannot be inferred from the progress denominator.
     */
    public function test_hidden_grade_completion(): void {
        global $CFG;
        require_once($CFG->libdir . "/completionlib.php");
        require_once($CFG->libdir . "/gradelib.php");
        [$company, $catalog, $class, $course, $user] = $this->fixture();
        $assign = $this->getDataGenerator()->create_module("assign", [
            "course" => $course->id, "grade" => 100, "completion" => COMPLETION_TRACKING_AUTOMATIC,
            "completiongradeitemnumber" => 0,
        ]);
        $item = \grade_item::fetch(["courseid" => $course->id, "itemtype" => "mod",
            "itemmodule" => "assign", "iteminstance" => $assign->id, "itemnumber" => 0]);
        $cm = get_fast_modinfo($course->id)->get_cm($assign->cmid);
        $this->assertNotNull($cm->completiongradeitemnumber);
        $item->set_hidden(1);
        $this->assertFalse(\koperedashboard_corporate\service\completion_visibility::allowed($cm, (int)$user->id));
        $row = (new progress_service())->individual($company, $catalog, (int)$user->id);
        $this->assertNull($row["progress"]);
        $this->assertNull($row["coursecomplete"]);
        $this->assertSame([], $row["activities"]);
        $this->assertSame([], $row["grades"]);
    }

    /**
     * Newly enrolled participants without access are not immediately inactive.
     */
    public function test_inactivity_window(): void {
        global $DB;
        [$company, $catalog, $class, $course, $user] = $this->fixture();
        $service = new progress_service();
        $row = $service->individual($company, $catalog, (int)$user->id);
        $this->assertTrue($row["accessknown"]);
        $this->assertEquals(0, $row["lastaccess"]);
        $this->assertFalse($row["inactive"]);
        $DB->set_field("koperedashboard_corp_enrol", "timecreated", time() - 31 * DAYSECS,
            ["companyid" => $company, "catalogid" => $catalog, "userid" => $user->id]);
        $this->assertTrue($service->individual($company, $catalog, (int)$user->id)["inactive"]);
        $DB->insert_record("user_lastaccess", (object)["userid" => $user->id,
            "courseid" => $course->id, "timeaccess" => time()]);
        $this->assertFalse($service->individual($company, $catalog, (int)$user->id)["inactive"]);
    }

    /**
     * Boundary and invalid enrolment creation dates use the same policy as cron reminders.
     */
    public function test_inactivity_boundary(): void {
        $now = 40 * DAYSECS;
        $this->assertFalse(\koperedashboard_corporate\service\inactivity::is_due(0, $now, $now, 30));
        $this->assertTrue(\koperedashboard_corporate\service\inactivity::is_due(0, 10 * DAYSECS, $now, 30));
        $this->assertFalse(\koperedashboard_corporate\service\inactivity::is_due(0, 0, $now, 30));
        $this->assertFalse(\koperedashboard_corporate\service\inactivity::is_due($now, 10 * DAYSECS, $now, 30));
    }

    /**
     * Stale or manipulated course metadata cannot broaden native separate-group scope.
     */
    public function test_class_scope_uses_authorized_course_metadata(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . "/group/lib.php");
        [$company, $catalog, $class, $course] = $this->fixture();
        $DB->set_field("course", "groupmode", SEPARATEGROUPS, ["id" => $course->id]);
        rebuild_course_cache($course->id, true);
        $actor = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        $context = \context_system::instance();
        foreach ([company_access::VIEW, company_access::VIEW_PROGRESS, "moodle/course:viewparticipants",
                "moodle/user:viewdetails", "report/progress:view"] as $capability) {
            assign_capability($capability, CAP_ALLOW, $role, $context->id);
        }
        assign_capability("moodle/site:accessallgroups", CAP_PROHIBIT, $role, $context->id);
        role_assign($role, $actor->id, $context->id);
        $this->getDataGenerator()->enrol_user($actor->id, $course->id);
        foreach (["view", "viewprogress"] as $permission) {
            $DB->insert_record("koperedashboard_corp_grant", (object)[
                "companyid" => $company, "userid" => $actor->id, "permission" => $permission,
                "status" => 1, "timecreated" => time(), "timemodified" => time(),
            ]);
        }
        $this->setUser($actor);
        $repo = new progress_repository();
        $authorized = $repo->course($company, $catalog);
        $this->assertEquals(SEPARATEGROUPS, $authorized->groupmode);
        $this->assertFalse(has_capability("moodle/site:accessallgroups", \context_course::instance($course->id)));
        $this->assertSame([], $repo->classes($company, $catalog, $authorized));
        $stale = clone $authorized;
        $stale->groupmode = NOGROUPS;
        $stale->defaultgroupingid = 0;
        $this->assertSame([], $repo->classes($company, $catalog, $stale));
        $groupid = $DB->get_field("koperedashboard_corp_class", "groupid", ["id" => $class], MUST_EXIST);
        $this->setAdminUser();
        groups_add_member($groupid, $actor->id);
        $this->setUser($actor);
        $this->assertArrayHasKey($class, $repo->classes($company, $catalog, $stale));
    }
}
