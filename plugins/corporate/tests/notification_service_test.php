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
 * Opt-in notification processing and privacy tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\notification\rules;
use koperedashboard_corporate\repository\notification_repository;
use koperedashboard_corporate\service\notification_configuration;
use koperedashboard_corporate\service\notification_service;

/**
 * Test unattended authorization, bounded attempts and privacy without real message delivery.
 *
 * @covers \koperedashboard_corporate\service\notification_service
 * @covers \koperedashboard_corporate\service\notification_configuration
 * @covers \koperedashboard_corporate\repository\notification_repository
 * @covers \koperedashboard_corporate\notification\recipient_access
 * @covers \koperedashboard_corporate\notification\licence_provider
 * @covers \koperedashboard_corporate\notification\participant_provider
 * @covers \koperedashboard_corporate\notification\academic_conditions
 * @covers \koperedashboard_corporate\notification\binding_access
 * @covers \koperedashboard_corporate\privacy\provider
 */
final class notification_service_test extends advanced_testcase {
    /**
     * Create one company, visible course, expiring licence and explicitly delegated manager.
     *
     * @param string $code Company code.
     * @return array
     */
    private function fixture(string $code = "A"): array {
        global $DB;
        $now = time();
        $company = (int)$DB->insert_record("koperedashboard_corp_company", (object)[
            "name" => $code, "idnumber" => $code, "status" => 1, "timecreated" => $now, "timemodified" => $now,
        ]);
        $course = $this->getDataGenerator()->create_course();
        $catalog = (int)$DB->insert_record("koperedashboard_corp_course", (object)[
            "companyid" => $company, "courseid" => $course->id, "status" => 1,
            "timecreated" => $now, "timemodified" => $now,
        ]);
        $DB->insert_record("koperedashboard_corp_license", (object)[
            "companyid" => $company, "catalogid" => $catalog, "quantity" => 10,
            "unlimited" => 0, "reusable" => 1, "validfrom" => 0, "validuntil" => $now + 20 * DAYSECS,
            "status" => 1, "revision" => 1, "timecreated" => $now, "timemodified" => $now,
        ]);
        $manager = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        $context = \context_system::instance();
        foreach ([company_access::VIEW, company_access::MANAGE_LICENSES,
                company_access::MANAGE_NOTIFICATIONS, "moodle/course:view", "moodle/category:viewcourselist"] as $capability) {
            assign_capability($capability, CAP_ALLOW, $role, $context->id);
        }
        role_assign($role, $manager->id, $context->id);
        foreach (["view", "managelicenses", "managenotifications"] as $permission) {
            $DB->insert_record("koperedashboard_corp_grant", (object)["companyid" => $company, "userid" => $manager->id,
                "permission" => $permission, "status" => 1, "timecreated" => $now, "timemodified" => $now]);
        }
        return [$company, $course, $manager, $now];
    }

    /**
     * Enable one rule via the authorized configuration service.
     *
     * @param int $company Company.
     * @param string $key Rule.
     * @return int
     */
    private function enable(int $company, string $key = "expiring"): int {
        $config = new notification_configuration();
        $rule = $config->get($company, $key);
        $rule->enabled = 1;
        return $config->save($company, $key, $rule);
    }

    /**
     * Default disabled, company isolation, explicit recipients and rolling interval.
     */
    public function test_opt_in_isolation_and_periodicity(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$company, $course, $manager, $now] = $this->fixture();
        $this->fixture("B");
        $sent = [];
        $service = new notification_service(static function($rule, $notice, $user) use (&$sent) {
            $sent[] = [$rule->companyid, $user->id];
            return true;
        });
        $this->assertSame(0, $service->run($now));
        $this->enable($company);
        // No administrator session is used for the scheduled task's authorization.
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertSame(1, $service->run($now));
        $this->assertEquals([[$company, $manager->id]], $sent);
        $this->assertSame(0, $service->run($now));
        $this->assertSame(0, $service->run($now + DAYSECS));
        $this->assertSame(1, $service->run($now + 8 * DAYSECS));
    }

    /**
     * Revoking the configuring manager or hiding the course prevents new notices.
     */
    public function test_revocation_and_hidden_course(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$company, $course, $manager, $now] = $this->fixture();
        $this->setUser($manager);
        $this->enable($company);
        $service = new notification_service(function() {
            $this->fail("Unauthorized notification attempt.");
        });
        $DB->set_field("course", "visible", 0, ["id" => $course->id]);
        $this->assertSame(0, $service->run($now));
        $DB->set_field("course", "visible", 1, ["id" => $course->id]);
        $DB->set_field("koperedashboard_corp_grant", "status", 0,
            ["companyid" => $company, "userid" => $manager->id, "permission" => "managenotifications"]);
        $this->assertSame(0, $service->run($now + DAYSECS));
    }

    /**
     * An uncertain result and a rejected result are never replayed within the occurrence.
     */
    public function test_uncertain_and_declined(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$company, $course, $manager, $now] = $this->fixture();
        $this->enable($company);
        $calls = 0;
        $service = new notification_service(static function() use (&$calls) {
            $calls++;
            throw new \RuntimeException("Simulated processor interruption");
        });
        $this->assertSame(1, $service->run($now));
        $this->assertEquals(notification_repository::UNCERTAIN,
            $DB->get_field("koperedashboard_corp_notice", "status", ["companyid" => $company]));
        $this->assertSame(0, $service->run($now));
        $this->assertSame(1, $calls);
        $service = new notification_service(static function() {
            return false;
        });
        $this->assertSame(1, $service->run($now + 8 * DAYSECS));
        $this->assertTrue($DB->record_exists("koperedashboard_corp_notice",
            ["companyid" => $company, "status" => notification_repository::DECLINED]));
    }

    /**
     * Enforce unique reservation, rolling global recipient cap, and bounded retention.
     */
    public function test_reservation_limit_and_cleanup(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$company, $course, $manager, $now] = $this->fixture();
        $id = $this->enable($company, "completed");
        $rule = $DB->get_record("koperedashboard_corp_notify", ["id" => $id], "*", MUST_EXIST);
        $repo = new notification_repository();
        $lock = \core\lock\lock_config::get_lock_factory("koperedashboard_corporate")->get_lock("companies", 10);
        try {
            for ($i = 0; $i < 5; $i++) {
                $notice = ["userid" => $manager->id, "occurrence" => "event:" . $i];
                $this->assertNotNull($repo->reserve($rule, $notice, $now));
                $this->assertNull($repo->reserve($rule, $notice, $now));
            }
            $this->assertNull($repo->reserve($rule, ["userid" => $manager->id, "occurrence" => "event:5"], $now));
            $repo->cleanup($now + 2 * DAYSECS);
            $this->assertEquals(5, $DB->count_records("koperedashboard_corp_notice",
                ["status" => notification_repository::UNCERTAIN]));
            $repo->cleanup($now + 181 * DAYSECS);
            $this->assertEquals(0, $DB->count_records("koperedashboard_corp_notice"));
        } finally {
            $lock->release();
        }
    }

    /**
     * Concurrent cron lock prevents another dispatch.
     */
    public function test_cron_lock(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$company, $course, $manager, $now] = $this->fixture();
        $this->enable($company);
        // Database advisory locks may be reentrant on the same connection.
        // Use Moodle's file locks to exercise contention within this process.
        $previous = $CFG->lock_factory ?? null;
        $CFG->lock_factory = \core\lock\file_lock_factory::class;
        $lock = null;
        try {
            $lock = \core\lock\lock_config::get_lock_factory("koperedashboard_corporate")
                ->get_lock("notification-cron", 10);
            $this->assertInstanceOf(\core\lock\lock::class, $lock);
            $calls = 0;
            $service = new notification_service(static function() use (&$calls) {
                $calls++;
                return true;
            });
            $this->assertSame(0, $service->run($now));
            $this->assertSame(0, $calls);
            $this->assertFalse($DB->record_exists("koperedashboard_corp_notice", ["companyid" => $company]));
        } finally {
            if ($lock) {
                $lock->release();
            }
            if ($previous === null) {
                unset($CFG->lock_factory);
            } else {
                $CFG->lock_factory = $previous;
            }
        }
    }

    /**
     * Owner erasure disables their rules and removes only their local notice history.
     */
    public function test_privacy_owner_erasure(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$company, $course, $manager, $now] = $this->fixture();
        $this->setUser($manager);
        $id = $this->enable($company);
        $service = new notification_service(static function() {
            return true;
        });
        $this->assertSame(1, $service->run($now));
        $this->setAdminUser();
        $approved = new \core_privacy\local\request\approved_contextlist($manager, "koperedashboard_corporate",
            [\context_system::instance()->id]);
        \koperedashboard_corporate\privacy\provider::delete_data_for_user($approved);
        $rule = $DB->get_record("koperedashboard_corp_notify", ["id" => $id], "*", MUST_EXIST);
        $this->assertEmpty($rule->enabled);
        $this->assertNull($rule->ownerid);
        $this->assertFalse($DB->record_exists("koperedashboard_corp_notice", ["userid" => $manager->id]));
    }

    /**
     * Unknown rules, invalid audience and intervals cannot be configured.
     *
     * @covers \koperedashboard_corporate\notification\rules
     */
    public function test_invalid_audience(): void {
        $this->expectException(\moodle_exception::class);
        rules::normalize("expiring", 1, "student", 30, 7);
    }

    /**
     * Student reminders require an active owned binding and visible tracked activities.
     */
    public function test_student_pending_and_suspension(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . "/completionlib.php");
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config("enablecompletion", 1);
        set_config("enrol_plugins_enabled", implode(",", array_unique(array_merge(array_keys(enrol_get_plugins(true)), ["self"]))));
        [$company, $course, $manager, $now] = $this->fixture();
        $DB->set_field("course", "enablecompletion", 1, ["id" => $course->id]);
        $DB->set_field("course", "startdate", $now - 20 * DAYSECS, ["id" => $course->id]);
        $catalog = (int)$DB->get_field("koperedashboard_corp_course", "id",
            ["companyid" => $company, "courseid" => $course->id]);
        $class = (new \koperedashboard_corporate\service\class_service())->save($company, $catalog, 0, (object)[
            "name" => "Class", "idnumber" => "A", "description" => "", "capacity" => 10,
            "timestart" => 0, "timeend" => 0, "status" => 1,
        ], 0);
        $student = $this->getDataGenerator()->create_user();
        (new \koperedashboard_corporate\service\member_service())->set_active($company, (int)$student->id, true);
        $enrol = new \koperedashboard_corporate\service\enrolment_service();
        $enrol->confirm($enrol->plan($company, $catalog, $class, [(int)$student->id], "enrol"));
        $binding = $DB->get_record("koperedashboard_corp_enrol", ["companyid" => $company, "userid" => $student->id]);
        $DB->set_field("koperedashboard_corp_enrol", "timecreated", $now - 20 * DAYSECS, ["id" => $binding->id]);
        $this->getDataGenerator()->create_module("page",
            ["course" => $course->id, "completion" => COMPLETION_TRACKING_MANUAL, "visible" => 0]);
        $this->enable($company, "pending");
        $sent = [];
        $service = new notification_service(static function($rule, $notice, $user) use (&$sent) {
            $sent[] = $user->id;
            return true;
        });
        $this->assertSame(0, $service->run($now));
        $this->getDataGenerator()->create_module("page",
            ["course" => $course->id, "completion" => COMPLETION_TRACKING_MANUAL, "visible" => 1]);
        $this->assertSame(1, $service->run($now));
        $this->assertEquals([$student->id], $sent);
        $DB->set_field("user", "suspended", 1, ["id" => $student->id]);
        $this->assertSame(0, $service->run($now + 8 * DAYSECS));
    }

    /**
     * Reject stale configuration submissions after a concurrent edit.
     */
    public function test_stale_rule_configuration(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$company] = $this->fixture();
        $service = new notification_configuration();
        $old = $service->get($company, "expiring");
        $this->enable($company);
        $old->enabled = 1;
        $this->expectException(\moodle_exception::class);
        $service->save($company, "expiring", $old);
    }
}
