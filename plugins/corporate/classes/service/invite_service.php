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
 * Single-use account-bound invitations.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use context_system;
use koperedashboard_corporate\access\company_access;
use local_kopere_dashboard\api\subplugin_manager;
use local_kopere_dashboard\audit\manager as audit_manager;
use moodle_exception;
use stdClass;

/**
 * Send a secret by email only; persist only its SHA-256 digest.
 */
final class invite_service {
    /**
     * Invite an existing account; direct site-wide lookup is reserved to global managers.
     *
     * @param int $companyid Company identifier.
     * @param int $userid Existing account.
     */
    public function send(int $companyid, int $userid): void {
        global $DB;
        $members = new member_service();
        $token = bin2hex(random_bytes(32));
        $inviteid = $members->locked(function() use ($companyid, $userid, $token, $DB, $members) {
            $members->require_target($companyid, $userid);
            if (!$DB->record_exists("koperedashboard_corp_company", ["id" => $companyid, "status" => 1])
                    || isguestuser($userid) || is_siteadmin($userid) || !$DB->record_exists("user", [
                        "id" => $userid, "deleted" => 0, "suspended" => 0, "confirmed" => 1,
                    ])) {
                throw new moodle_exception("accessdenied", "koperedashboard_corporate");
            }
            if ($DB->count_records_select("koperedashboard_corp_invite",
                    "companyid = :companyid AND timecreated > :since",
                    ["companyid" => $companyid, "since" => time() - HOURSECS]) >= 20) {
                throw new moodle_exception("invitelimit", "koperedashboard_corporate");
            }
            $DB->set_field("koperedashboard_corp_invite", "status", 2,
                ["companyid" => $companyid, "userid" => $userid, "status" => 0]);
            $id = $DB->insert_record("koperedashboard_corp_invite", (object)[
                "companyid" => $companyid, "userid" => $userid, "tokenhash" => hash("sha256", $token),
                "status" => 0, "timecreated" => time(), "timemodified" => time(), "timeexpires" => time() + 7 * DAYSECS,
            ]);
            $this->audit((int)$id, $companyid, "invite_created");
            return (int)$id;
        });
        $user = $DB->get_record("user", ["id" => $userid], "*", MUST_EXIST);
        $link = new \moodle_url("/local/kopere_dashboard/plugins/corporate/invite_accept.php");
        $message = get_string_manager()->get_string("invitebody", "koperedashboard_corporate",
            (object)["url" => $link->out(false), "token" => $token], $user->lang);
        if (!email_to_user($user, \core_user::get_noreply_user(),
                get_string_manager()->get_string("invitesubject", "koperedashboard_corporate", null, $user->lang), $message)) {
            $this->revoke($companyid, $inviteid);
            throw new moodle_exception("invitemailfailed", "koperedashboard_corporate");
        }
    }

    /**
     * Validate an invitation against the current logged-in account.
     *
     * @param string $token Raw secret.
     * @return stdClass
     */
    public function valid_invite(string $token): stdClass {
        global $DB, $USER;
        if (!isloggedin() || isguestuser() || !subplugin_manager::is_plugin_enabled("koperedashboard_corporate")
                || !preg_match("/^[a-f0-9]{64}$/D", $token)) {
            throw new moodle_exception("invalidinvite", "koperedashboard_corporate");
        }
        $record = $DB->get_record("koperedashboard_corp_invite", [
            "tokenhash" => hash("sha256", $token), "userid" => $USER->id, "status" => 0,
        ]);
        if (!$record || $record->timeexpires <= time()
                || is_siteadmin($USER->id)
                || !$DB->record_exists("user", ["id" => $USER->id, "deleted" => 0, "suspended" => 0, "confirmed" => 1])
                || !$DB->record_exists("koperedashboard_corp_company", ["id" => $record->companyid, "status" => 1])) {
            throw new moodle_exception("invalidinvite", "koperedashboard_corporate");
        }
        return $record;
    }

    /**
     * Redeem the secret once in the same transaction as the association.
     *
     * @param string $token Raw secret.
     */
    public function accept(string $token): void {
        global $DB;
        $members = new member_service();
        $members->locked(function() use ($token, $DB, $members) {
            $invite = $this->valid_invite($token);
            $members->apply((int)$invite->companyid, (int)$invite->userid, true, $token);
            $DB->update_record("koperedashboard_corp_invite", (object)[
                "id" => $invite->id, "status" => 1, "timemodified" => time(),
            ]);
            $this->audit((int)$invite->id, (int)$invite->companyid, "invite_accepted");
        });
    }

    /**
     * Revoke a pending invitation without affecting the account.
     *
     * @param int $companyid Company identifier.
     * @param int $inviteid Invitation identifier.
     */
    public function revoke(int $companyid, int $inviteid): void {
        global $DB;
        (new member_service())->locked(function() use ($DB, $companyid, $inviteid) {
            (new company_access())->require_permission($companyid, "manageusers");
            $record = $DB->get_record("koperedashboard_corp_invite", ["id" => $inviteid, "companyid" => $companyid]);
            if (!$record) {
                throw new moodle_exception("accessdenied", "koperedashboard_corporate");
            }
            if ((int)$record->status === 0) {
                $DB->update_record("koperedashboard_corp_invite", (object)[
                    "id" => $inviteid, "status" => 2, "timemodified" => time(),
                ]);
                $this->audit($inviteid, $companyid, "invite_revoked");
            }
        });
    }

    /**
     * Audit a lifecycle change without logging the secret.
     *
     * @param int $id Invitation identifier.
     * @param int $companyid Company identifier.
     * @param string $action Action key.
     */
    private function audit(int $id, int $companyid, string $action): void {
        audit_manager::log("koperedashboard_corporate", $action, "koperedashboard_corp_invite", $id, "",
            context_system::instance()->id, ["companyid" => $companyid]);
    }
}
