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
 * Company manager delegation.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use context_system;
use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\repository\grant_repository;
use local_kopere_dashboard\audit\manager as audit_manager;
use moodle_exception;

/**
 * Authorize and serialize corporate grant changes without assigning Moodle roles.
 */
final class manager_service {
    /**
     * Return permission keys the actor may delegate.
     *
     * @param int $companyid Company identifier.
     * @return array
     */
    public function delegable(int $companyid): array {
        $access = new company_access();
        $access->require_permission($companyid, "managemanagers");
        $result = [];
        foreach (company_access::operation_capabilities() as $key => $capability) {
            if (in_array($key, ["managemanagers", "manageoffers"], true) && !$access->is_global_manager()) {
                continue;
            }
            if ($access->can_manage($companyid, $key)) {
                $result[$key] = $capability;
            }
        }
        return $result;
    }

    /**
     * Check whether a target is editable without disclosing unrelated accounts.
     *
     * @param int $companyid Company identifier.
     * @param int $userid Target identifier.
     * @return bool
     */
    public function can_edit_target(int $companyid, int $userid): bool {
        global $DB, $USER;
        $access = new company_access();
        if (!$access->can_manage($companyid, "managemanagers") || $userid <= 0 || $userid === (int)$USER->id
                || isguestuser($userid) || is_siteadmin($userid)) {
            return false;
        }
        if (!$DB->record_exists("user", ["id" => $userid, "deleted" => 0])) {
            return false;
        }
        if ($access->is_global_manager()) {
            return true;
        }
        if (has_capability(company_access::MANAGE_ALL, context_system::instance(), $userid)) {
            return false;
        }
        $repository = new grant_repository();
        if (!$repository->is_candidate($companyid, $userid)) {
            return false;
        }
        $allowed = $this->delegable($companyid);
        foreach ($repository->active_permissions($companyid, $userid) as $permission) {
            if (!isset($allowed[$permission])) {
                return false;
            }
        }
        return true;
    }

    /**
     * Require authorization for a specific target.
     *
     * @param int $companyid Company identifier.
     * @param int $userid Target identifier.
     */
    public function require_target(int $companyid, int $userid): void {
        if (!$this->can_edit_target($companyid, $userid)) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
    }

    /**
     * Capture the exact permissions displayed by a manager edit form.
     *
     * The revision is a concurrency check, not an authorization credential.
     * Always revalidate the actor, target and native capabilities before writing.
     *
     * @param int $companyid Company identifier.
     * @param int $userid Target identifier.
     * @return array Permissions, delegable operations and revision.
     */
    public function edit_state(int $companyid, int $userid): array {
        global $DB, $USER;
        $this->require_target($companyid, $userid);
        $allowed = $this->delegable($companyid);
        $records = $DB->get_records("koperedashboard_corp_grant",
            ["companyid" => $companyid, "userid" => $userid], "id ASC", "id, permission, status, timemodified");
        $permissions = [];
        $state = [];
        foreach ($records as $record) {
            $state[] = [(int)$record->id, $record->permission, (int)$record->status, (int)$record->timemodified];
            if ((int)$record->status === 1) {
                $permissions[] = $record->permission;
            }
        }
        $actorstate = [];
        $actorrecords = $DB->get_records("koperedashboard_corp_grant",
            ["companyid" => $companyid, "userid" => $USER->id], "id ASC", "id, permission, status, timemodified");
        foreach ($actorrecords as $record) {
            $actorstate[] = [(int)$record->id, $record->permission, (int)$record->status, (int)$record->timemodified];
        }
        sort($permissions, SORT_STRING);
        $revision = hash("sha256", json_encode([
            (int)$USER->id, $companyid, $userid, $allowed, $actorstate, $state,
        ], JSON_THROW_ON_ERROR));
        return ["permissions" => $permissions, "delegable" => $allowed, "revision" => $revision];
    }

    /**
     * Change supported permissions atomically, preserving unknown future permissions.
     *
     * @param int $companyid Company identifier.
     * @param int $userid Target identifier.
     * @param array $permissions Desired keys; empty revokes supported grants.
     * @param string|null $revision Expected edit state; null for trusted immediate service operations.
     */
    public function save(int $companyid, int $userid, array $permissions, ?string $revision = null): void {
        global $DB;
        $this->require_target($companyid, $userid);
        $lock = \core\lock\lock_config::get_lock_factory("koperedashboard_corporate")->get_lock("companies", 10);
        if (!$lock) {
            throw new moodle_exception("operationbusy", "koperedashboard_corporate");
        }
        try {
            $this->require_target($companyid, $userid);
            $allowed = $this->delegable($companyid);
            if ($revision !== null && !hash_equals($this->edit_state($companyid, $userid)["revision"], $revision)) {
                throw new moodle_exception("previewchanged", "koperedashboard_corporate");
            }
            foreach ($permissions as $permission) {
                if (!is_string($permission) || !isset($allowed[$permission])) {
                    throw new moodle_exception("accessdenied", "koperedashboard_corporate");
                }
                if (!has_capability($allowed[$permission], context_system::instance(), $userid)) {
                    throw new moodle_exception("missingmanagercapability", "koperedashboard_corporate");
                }
            }
            if ($permissions && !$DB->record_exists("user", [
                "id" => $userid, "deleted" => 0, "suspended" => 0, "confirmed" => 1,
            ])) {
                throw new moodle_exception("accessdenied", "koperedashboard_corporate");
            }
            $permissions = array_values(array_unique($permissions));
            if ($permissions && !in_array("view", $permissions, true)) {
                throw new moodle_exception("managerrequiresview", "koperedashboard_corporate");
            }
            $repository = new grant_repository();
            $transaction = $DB->start_delegated_transaction();
            try {
                $before = array_values(array_intersect(
                    $repository->active_permissions($companyid, $userid),
                    array_keys(company_access::operation_capabilities())
                ));
                sort($before);
                sort($permissions);
                if ($before !== $permissions) {
                    $grantid = 0;
                    foreach (array_keys(company_access::operation_capabilities()) as $key) {
                        $conditions = ["companyid" => $companyid, "userid" => $userid, "permission" => $key];
                        $record = $DB->get_record("koperedashboard_corp_grant", $conditions);
                        $status = (int)in_array($key, $permissions, true);
                        if ($record && (int)$record->status !== $status) {
                            $record->status = $status;
                            $record->timemodified = max(time(), (int)$record->timemodified + 1);
                            $DB->update_record("koperedashboard_corp_grant", $record);
                            $grantid = (int)$record->id;
                        } else if (!$record && $status) {
                            $grantid = (int)$DB->insert_record("koperedashboard_corp_grant", (object)($conditions + [
                                "status" => 1, "timecreated" => time(), "timemodified" => time(),
                            ]));
                        }
                    }
                    $action = !$before ? "assigned" : (!$permissions ? "revoked" : "updated");
                    $this->record_change($companyid, $userid, $grantid, $action, $before, $permissions);
                }
                $transaction->allow_commit();
            } catch (\Throwable $exception) {
                $transaction->rollback($exception);
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Record a native event and central audit without duplicating target identity in JSON.
     *
     * @param int $companyid Company identifier.
     * @param int $userid Target identifier.
     * @param int $grantid Changed grant.
     * @param string $action Event type.
     * @param array $before Previous permissions.
     * @param array $after Current permissions.
     */
    private function record_change(int $companyid, int $userid, int $grantid, string $action, array $before, array $after): void {
        $context = context_system::instance();
        $events = [
            "assigned" => \koperedashboard_corporate\event\manager_assigned::class,
            "updated" => \koperedashboard_corporate\event\manager_updated::class,
            "revoked" => \koperedashboard_corporate\event\manager_revoked::class,
        ];
        $event = $events[$action]::create([
            "context" => $context, "objectid" => $grantid, "relateduserid" => $userid,
            "other" => ["companyid" => $companyid],
        ]);
        $event->trigger();
        audit_manager::log("koperedashboard_corporate", "manager_" . $action,
            "koperedashboard_corp_grant", $grantid, "", $context->id,
            ["companyid" => $companyid, "before" => $before, "after" => $after]);
    }
}
