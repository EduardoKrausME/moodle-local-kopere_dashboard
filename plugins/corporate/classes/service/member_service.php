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
 * Corporate membership business rules.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use context_system;
use koperedashboard_corporate\access\company_access;
use local_kopere_dashboard\audit\manager as audit_manager;
use moodle_exception;
use stdClass;

/**
 * Manage corporate links without assigning roles or editing existing accounts.
 */
final class member_service {
    /**
     * Check access for direct association of a user.
     *
     * @param int $companyid Company identifier.
     * @param int $userid User identifier.
     */
    public function require_target(int $companyid, int $userid): void {
        global $DB;
        $access = new company_access();
        $access->require_permission($companyid, "manageusers");
        if (!$access->is_global_manager() && !$DB->record_exists("koperedashboard_corp_member", [
            "companyid" => $companyid, "userid" => $userid,
        ])) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
    }

    /**
     * Add or reactivate a link, or deactivate it without touching the Moodle account.
     *
     * @param int $companyid Company identifier.
     * @param int $userid User identifier.
     * @param bool $active Desired state.
     */
    public function set_active(int $companyid, int $userid, bool $active): void {
        $this->require_target($companyid, $userid);
        $this->locked(function() use ($companyid, $userid, $active) {
            $this->require_target($companyid, $userid);
            $this->apply($companyid, $userid, $active);
        });
    }

    /**
     * Serialize corporate writes and wrap them in a delegated transaction.
     *
     * @param callable $operation Operation.
     * @return mixed
     */
    public function locked(callable $operation) {
        global $DB;
        $lock = \core\lock\lock_config::get_lock_factory("koperedashboard_corporate")->get_lock("companies", 10);
        if (!$lock) {
            throw new moodle_exception("operationbusy", "koperedashboard_corporate");
        }
        try {
            $transaction = $DB->start_delegated_transaction();
            try {
                $result = $operation();
                $transaction->allow_commit();
                return $result;
            } catch (\Throwable $exception) {
                $transaction->rollback($exception);
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Apply a checked membership mutation under the companies lock.
     * Invitation redemption is independently authorized by its token and user.
     *
     * @param int $companyid Company identifier.
     * @param int $userid User identifier.
     * @param bool $active Desired state.
     * @param string $token Invitation secret, only for self-redemption.
     */
    public function apply(int $companyid, int $userid, bool $active, string $token = ""): void {
        global $DB, $USER;
        if ($token === "") {
            $this->require_target($companyid, $userid);
        } else {
            if (!$active || $userid !== (int)$USER->id) {
                throw new moodle_exception("accessdenied", "koperedashboard_corporate");
            }
            $invite = (new invite_service())->valid_invite($token);
            if ((int)$invite->companyid !== $companyid || (int)$invite->userid !== $userid) {
                throw new moodle_exception("invalidinvite", "koperedashboard_corporate");
            }
        }
        $company = $DB->get_record("koperedashboard_corp_company", ["id" => $companyid, "status" => 1]);
        $user = $DB->get_record("user", ["id" => $userid, "deleted" => 0]);
        if (!$company || !$user || isguestuser($userid)
                || ($active && ($user->suspended || !$user->confirmed || is_siteadmin($userid)))) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $conditions = ["companyid" => $companyid, "userid" => $userid];
        $record = $DB->get_record("koperedashboard_corp_member", $conditions);
        if (!$record && !$active) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        if (!$active && $DB->record_exists("koperedashboard_corp_enrol", $conditions + ["status" => 1])) {
            throw new moodle_exception("memberactiveenrolments", "koperedashboard_corporate");
        }
        $cohorts = new cohort_service();
        $cohortid = $cohorts->ensure($company);
        // A previously external member is never removed by adopting a corporate link.
        if (!$active && $record && (int)$record->status === 0) {
            $this->revoke_pending_invites($companyid, $userid);
            return;
        }
        if ($active && (!$record || !(int)$record->status)
                && $DB->record_exists("cohort_members", ["cohortid" => $cohortid, "userid" => $userid])) {
            throw new moodle_exception("cohortconflict", "koperedashboard_corporate");
        }
        $cohorts->synchronize($cohortid, $userid, $active);
        if ($record && (int)$record->status === (int)$active) {
            return;
        }
        $data = (object)($conditions + [
            "status" => (int)$active, "timemodified" => time(), "timeended" => $active ? null : time(),
        ]);
        if ($record) {
            $data->id = $record->id;
            $DB->update_record("koperedashboard_corp_member", $data);
        } else {
            $data->timecreated = time();
            $data->id = $DB->insert_record("koperedashboard_corp_member", $data);
        }
        if (!$active) {
            // A pending invitation must not silently reactivate an explicitly deactivated membership.
            $this->revoke_pending_invites($companyid, $userid);
        }
        $action = $active ? "member_associated" : "member_deactivated";
        $class = $active ? \koperedashboard_corporate\event\member_associated::class :
            \koperedashboard_corporate\event\member_deactivated::class;
        $class::create([
            "context" => context_system::instance(), "objectid" => $data->id,
            "relateduserid" => $userid, "other" => ["companyid" => $companyid],
        ])->trigger();
        audit_manager::log("koperedashboard_corporate", $action, "koperedashboard_corp_member",
            $data->id, "", context_system::instance()->id, ["companyid" => $companyid]);
    }

    /**
     * Create an explicitly authorized manual account and associate it atomically.
     *
     * @param int $companyid Company identifier.
     * @param stdClass $data Allowed user fields.
     * @return int
     */
    public function create(int $companyid, stdClass $data): int {
        return $this->locked(function() use ($companyid, $data) {
            return $this->create_checked($companyid, $data);
        });
    }

    /**
     * Create a user under a locked transaction, never change an existing account.
     *
     * @param int $companyid Company identifier.
     * @param stdClass $data User data.
     * @return int
     */
    public function create_checked(int $companyid, stdClass $data): int {
        global $CFG, $DB;
        $access = new company_access();
        $access->require_permission($companyid, "manageusers");
        if (!$access->is_global_manager() || !has_capability("moodle/user:create", context_system::instance())) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $username = trim((string)$data->username);
        $email = \core_text::strtolower(trim((string)$data->email));
        $firstname = trim(clean_param($data->firstname, PARAM_TEXT));
        $lastname = trim(clean_param($data->lastname, PARAM_TEXT));
        if ($username === "" || \core_text::strlen($username) > 100
                || $username !== clean_param($username, PARAM_USERNAME) || !validate_email($email)
                || $firstname === "" || $lastname === "" || \core_text::strlen($firstname) > 100
                || \core_text::strlen($lastname) > 100 || \core_text::strlen($email) > 100) {
            throw new moodle_exception("invalidfield", "koperedashboard_corporate");
        }
        if ($DB->record_exists("user", ["username" => $username, "mnethostid" => $CFG->mnet_localhost_id])
                || $DB->record_exists_sql("SELECT id FROM {user} WHERE deleted = 0 AND "
                    . $DB->sql_equal("email", ":email", false), ["email" => $email])) {
            throw new moodle_exception("duplicateaccount", "koperedashboard_corporate");
        }
        require_once($CFG->dirroot . "/user/lib.php");
        $userid = user_create_user((object)[
            "username" => $username, "email" => $email, "firstname" => $firstname, "lastname" => $lastname,
            "auth" => "manual", "confirmed" => 1, "mnethostid" => $CFG->mnet_localhost_id,
            "password" => generate_password(32),
        ]);
        set_user_preference("auth_forcepasswordchange", 1, $userid);
        $this->apply($companyid, (int)$userid, true);
        return (int)$userid;
    }

    /**
     * Report differences without removing externally added cohort memberships.
     *
     * @param int $companyid Company identifier.
     * @return array
     */
    public function differences(int $companyid): array {
        global $DB;
        (new company_access())->require_permission($companyid, "manageusers");
        $company = $DB->get_record("koperedashboard_corp_company", ["id" => $companyid], "*", MUST_EXIST);
        $cohortid = (int)$company->cohortid;
        // A damaged association must not expose counts from another company's cohort.
        $broken = $cohortid && !$DB->record_exists("cohort", [
            "id" => $cohortid, "component" => "koperedashboard_corporate",
            "contextid" => context_system::instance()->id, "idnumber" => "corporate-" . $companyid,
        ]);
        if ($broken) {
            return ["missing" => 0, "extra" => 0, "broken" => true];
        }
        $missing = $DB->get_fieldset_sql("SELECT m.userid FROM {koperedashboard_corp_member} m
            JOIN {user} u ON u.id = m.userid WHERE m.companyid = :companyid AND m.status = 1
            AND u.deleted = 0 AND u.suspended = 0 AND u.confirmed = 1 AND NOT EXISTS (SELECT 1 FROM {cohort_members} cm
            WHERE cm.cohortid = :cohortid AND cm.userid = m.userid)", ["companyid" => $companyid, "cohortid" => $cohortid]);
        $extra = $cohortid ? $DB->get_fieldset_sql("SELECT cm.userid FROM {cohort_members} cm
            WHERE cm.cohortid = :cohortid AND NOT EXISTS (SELECT 1 FROM {koperedashboard_corp_member} m
            WHERE m.companyid = :companyid AND m.userid = cm.userid AND m.status = 1)",
            ["cohortid" => $cohortid, "companyid" => $companyid]) : [];
        return ["missing" => count($missing), "extra" => count($extra), "broken" => false];
    }

    /**
     * Repair missing projected memberships only, leaving external additions untouched.
     *
     * @param int $companyid Company identifier.
     */
    public function reconcile(int $companyid): void {
        global $DB;
        $this->locked(function() use ($companyid, $DB) {
            (new company_access())->require_permission($companyid, "manageusers");
            $company = $DB->get_record("koperedashboard_corp_company", ["id" => $companyid, "status" => 1], "*", MUST_EXIST);
            $cohort = new cohort_service();
            $cohortid = $cohort->ensure($company);
            $cohort->require_safe($cohortid);
            $users = $DB->get_fieldset_sql("SELECT m.userid FROM {koperedashboard_corp_member} m
                JOIN {user} u ON u.id = m.userid WHERE m.companyid = :companyid AND m.status = 1
                AND u.deleted = 0 AND u.suspended = 0 AND u.confirmed = 1", ["companyid" => $companyid]);
            foreach ($users as $userid) {
                $cohort->synchronize($cohortid, (int)$userid, true);
            }
            audit_manager::log("koperedashboard_corporate", "members_reconciled", "koperedashboard_corp_company",
                $companyid, "", context_system::instance()->id, ["companyid" => $companyid]);
        });
    }

    /**
     * Prevent an outstanding invitation from undoing deactivation.
     *
     * @param int $companyid Company identifier.
     * @param int $userid Account identifier.
     */
    private function revoke_pending_invites(int $companyid, int $userid): void {
        global $DB;
        $pending = $DB->get_records("koperedashboard_corp_invite",
            ["companyid" => $companyid, "userid" => $userid, "status" => 0], "", "id");
        foreach ($pending as $invite) {
            $DB->update_record("koperedashboard_corp_invite", (object)[
                "id" => $invite->id, "status" => 2, "timemodified" => time(),
            ]);
            audit_manager::log("koperedashboard_corporate", "invite_revoked", "koperedashboard_corp_invite",
                $invite->id, "", context_system::instance()->id, ["companyid" => $companyid]);
        }
    }
}
