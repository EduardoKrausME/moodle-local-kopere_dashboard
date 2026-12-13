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
 * Manager authorization regression tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use context_system;
use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\repository\grant_repository;
use koperedashboard_corporate\service\manager_service;

/**
 * Test manager delegation, scope and revocation.
 *
 * @covers \koperedashboard_corporate\service\manager_service
 */
final class manager_service_test extends advanced_testcase {
    /**
     * Create a company fixture.
     *
     * @param string $code Unique company code.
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
     * Create an actor with explicitly assigned native corporate capabilities.
     *
     * @return \stdClass
     */
    private function actor(): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        $context = context_system::instance();
        foreach (company_access::operation_capabilities() as $capability) {
            assign_capability($capability, CAP_ALLOW, $role, $context->id);
        }
        role_assign($role, $user->id, $context->id);
        return $user;
    }

    /**
     * Verify multiple companies, idempotence and isolated revocation.
     */
    public function test_multiple_companies_and_revocation(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $a = $this->company("A");
        $b = $this->company("B");
        $target = $this->actor();
        $service = new manager_service();
        $service->save($a, (int)$target->id, ["view", "managecompanies"]);
        $service->save($b, (int)$target->id, ["view"]);
        $service->save($b, (int)$target->id, ["view"]);
        $this->assertEquals(3, $DB->count_records("koperedashboard_corp_grant", ["userid" => $target->id]));
        $service->save($a, (int)$target->id, []);
        $this->assertSame([], (new grant_repository())->active_permissions($a, (int)$target->id));
        $this->assertSame(["view"], (new grant_repository())->active_permissions($b, (int)$target->id));
        $this->setUser($target);
        $access = new company_access();
        $this->assertFalse($access->can_access($a));
        $this->assertTrue($access->can_access($b));
        $this->assertFalse(has_capability("local/kopere_dashboard:view", context_system::instance()));
    }

    /**
     * Verify scope, self-edit and higher permission denial.
     */
    public function test_delegation_boundaries(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $a = $this->company("A");
        $b = $this->company("B");
        $actor = $this->actor();
        $target = $this->actor();
        $higher = $this->actor();
        $outside = $this->actor();
        $service = new manager_service();
        $service->save($a, (int)$actor->id, ["view", "managemanagers"]);
        $service->save($a, (int)$target->id, ["view"]);
        $service->save($a, (int)$higher->id, ["view", "managecompanies"]);
        $service->save($b, (int)$outside->id, ["view"]);
        $this->setUser($actor);
        $this->assertTrue($service->can_edit_target($a, (int)$target->id));
        $this->assertFalse($service->can_edit_target($a, (int)$actor->id));
        $this->assertFalse($service->can_edit_target($a, (int)$higher->id));
        $this->assertFalse($service->can_edit_target($a, (int)$outside->id));
        $this->assertFalse($service->can_edit_target($b, (int)$outside->id));
        $this->assertSame(["view"], array_keys($service->delegable($a)));
        $this->expectException(\moodle_exception::class);
        $service->save($a, (int)$target->id, ["view", "managecompanies"]);
    }

    /**
     * Verify that delegated managers cannot create other delegators.
     */
    public function test_no_recursive_delegation(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $a = $this->company("A");
        $actor = $this->actor();
        $target = $this->actor();
        $service = new manager_service();
        $service->save($a, (int)$actor->id, ["view", "managemanagers"]);
        $service->save($a, (int)$target->id, ["view"]);
        $this->setUser($actor);
        $this->expectException(\moodle_exception::class);
        $service->save($a, (int)$target->id, ["view", "managemanagers"]);
    }

    /**
     * An old manager form cannot restore a permission revoked by another administrator.
     */
    public function test_stale_edit_cannot_restore_revoked_grant(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $this->company("A");
        $target = $this->actor();
        $service = new manager_service();
        $service->save($company, (int)$target->id, ["view", "manageusers"]);
        $state = $service->edit_state($company, (int)$target->id);
        $service->save($company, (int)$target->id, ["view"]);
        $before = $DB->get_records("koperedashboard_corp_grant", ["companyid" => $company], "id ASC");
        try {
            $service->save($company, (int)$target->id, ["view", "manageusers"], $state["revision"]);
            $this->fail("Expected stale manager edit rejection.");
        } catch (\moodle_exception $exception) {
            $this->assertSame("previewchanged", $exception->errorcode);
        }
        $this->assertEquals($before, $DB->get_records("koperedashboard_corp_grant", ["companyid" => $company], "id ASC"));
        $this->assertSame(["view"], $service->edit_state($company, (int)$target->id)["permissions"]);
    }

    /**
     * Loss of a delegable permission invalidates even a form for an unchanged target.
     */
    public function test_actor_permission_change_invalidates_edit(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $this->company("A");
        $actor = $this->actor();
        $target = $this->actor();
        $service = new manager_service();
        $service->save($company, (int)$actor->id, ["view", "managemanagers", "manageusers"]);
        $service->save($company, (int)$target->id, ["view"]);
        $this->setUser($actor);
        $state = $service->edit_state($company, (int)$target->id);
        $this->assertArrayHasKey("manageusers", $state["delegable"]);
        $this->setAdminUser();
        $service->save($company, (int)$actor->id, ["view", "managemanagers"]);
        $this->setUser($actor);
        $this->assertArrayNotHasKey("manageusers", $service->edit_state($company, (int)$target->id)["delegable"]);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string("previewchanged", "koperedashboard_corporate"));
        $service->save($company, (int)$target->id, [], $state["revision"]);
    }

    /**
     * A revision cannot be replayed across companies, actors or targets.
     */
    public function test_edit_revision_is_bound_to_scope(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $a = $this->company("A");
        $b = $this->company("B");
        $actor = $this->actor();
        $target = $this->actor();
        $other = $this->actor();
        $service = new manager_service();
        $service->save($a, (int)$actor->id, ["view", "managemanagers"]);
        foreach ([$a, $b] as $company) {
            $service->save($company, (int)$target->id, ["view"]);
        }
        $service->save($a, (int)$other->id, ["view"]);
        $revision = $service->edit_state($a, (int)$target->id)["revision"];
        $this->assertNotSame($revision, $service->edit_state($b, (int)$target->id)["revision"]);
        $this->assertNotSame($revision, $service->edit_state($a, (int)$other->id)["revision"]);
        $this->setUser($actor);
        $this->assertNotSame($revision, $service->edit_state($a, (int)$target->id)["revision"]);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string("previewchanged", "koperedashboard_corporate"));
        $service->save($a, (int)$target->id, [], $revision);
    }

    /**
     * Fresh edits remain usable, but revoke and regrant cannot revive a stale revision.
     */
    public function test_current_edit_and_regrant_revision(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $this->company("A");
        $target = $this->actor();
        $service = new manager_service();
        $service->save($company, (int)$target->id, ["view"]);
        $old = $service->edit_state($company, (int)$target->id)["revision"];
        $service->save($company, (int)$target->id, [], $old);
        $service->save($company, (int)$target->id, ["view"]);
        $current = $service->edit_state($company, (int)$target->id);
        $this->assertNotSame($old, $current["revision"]);
        $this->assertSame(["view"], $current["permissions"]);
        $service->save($company, (int)$target->id, ["view"], $current["revision"]);
        $this->assertSame($current, $service->edit_state($company, (int)$target->id));
        $service->save($company, (int)$target->id, ["view", "manageusers"], $current["revision"]);
        $this->assertSame(["manageusers", "view"], $service->edit_state($company, (int)$target->id)["permissions"]);
        $this->assertEquals(2, $DB->count_records("koperedashboard_corp_grant", ["companyid" => $company, "status" => 1]));
    }

    /**
     * Empty or forged edit revisions cannot silently fall back to an immediate write.
     */
    public function test_missing_edit_revision_rejected(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $this->company("A");
        $target = $this->actor();
        $service = new manager_service();
        $service->save($company, (int)$target->id, ["view"]);
        $before = $service->edit_state($company, (int)$target->id);
        foreach (["", str_repeat("0", 64)] as $revision) {
            try {
                $service->save($company, (int)$target->id, [], $revision);
                $this->fail("Expected invalid revision rejection.");
            } catch (\moodle_exception $exception) {
                $this->assertSame("previewchanged", $exception->errorcode);
            }
            $this->assertSame($before, $service->edit_state($company, (int)$target->id));
        }
    }

    /**
     * Revoking and restoring the actor's grant cannot revive an old delegated edit.
     */
    public function test_actor_regrant_invalidates_revision(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $this->company("A");
        $actor = $this->actor();
        $target = $this->actor();
        $service = new manager_service();
        $permissions = ["view", "managemanagers", "manageusers"];
        $service->save($company, (int)$actor->id, $permissions);
        $service->save($company, (int)$target->id, ["view"]);
        $this->setUser($actor);
        $old = $service->edit_state($company, (int)$target->id);
        $this->setAdminUser();
        $service->save($company, (int)$actor->id, ["view"]);
        $service->save($company, (int)$actor->id, $permissions);
        $this->setUser($actor);
        $current = $service->edit_state($company, (int)$target->id);
        $this->assertSame($old["delegable"], $current["delegable"]);
        $this->assertSame($old["permissions"], $current["permissions"]);
        $this->assertNotSame($old["revision"], $current["revision"]);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string("previewchanged", "koperedashboard_corporate"));
        $service->save($company, (int)$target->id, [], $old["revision"]);
    }
}
