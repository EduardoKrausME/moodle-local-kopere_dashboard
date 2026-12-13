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
 * Student card validation token service.
 *
 * @package    koperedashboard_attest
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_attest\service;

use koperedashboard_attest\helper\studentcard_helper;
use local_kopere_dashboard\api\subplugin_manager;
use moodle_exception;
use stdClass;

/**
 * Issues and verifies opaque student card credentials using the existing issue table.
 *
 * Student cards reserve tplid 0. The token column stores only a random selector;
 * the html column stores the SHA-256 verifier, not document HTML.
 */
class studentcard_token {
    /** @var int Student card validity in days. */
    public const VALID_DAYS = 180;

    /** @var int Reserved template ID for student cards. */
    public const TEMPLATE_ID = 0;

    /**
     * Whether public student card verification and issuance are enabled.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        $enabled = get_config("koperedashboard_attest", "studentcardpublicvalidation");
        return subplugin_manager::is_plugin_enabled("attest") && ($enabled === false || (bool) $enabled);
    }

    /**
     * Issue a card for an authorised, actively enrolled user.
     *
     * @param int $userid Student ID.
     * @return string Opaque public token.
     */
    public static function issue(int $userid): string {
        global $DB;

        if (!self::is_enabled()) {
            throw new moodle_exception("studentcardvalidationdisabled", "koperedashboard_attest");
        }
        studentcard_helper::get_target_user($userid);
        $course = studentcard_helper::get_first_visible_enrolled_course($userid);
        if (!$course) {
            throw new moodle_exception("studentcardnovisiblecourses", "koperedashboard_attest");
        }

        do {
            $selector = strtr(base64_encode(random_bytes(9)), "+/", "-_");
        } while ($DB->record_exists("koperedashboard_attest_issue", ["token" => $selector]));

        $token = "sc_" . $selector . bin2hex(random_bytes(16));
        $now = time();
        $DB->insert_record("koperedashboard_attest_issue", (object) [
            "tplid" => self::TEMPLATE_ID,
            "courseid" => $course->id,
            "userid" => $userid,
            "token" => $selector,
            "timecreated" => $now,
            "validuntil" => $now + self::VALID_DAYS * DAYSECS,
            "html" => hash("sha256", $token),
            "htmlsha1" => sha1($token),
        ]);

        return $token;
    }

    /**
     * Resolve a valid credential without exposing identity for rejected codes.
     *
     * @param string $token Presented public token.
     * @param int|null $now Optional reference time for expiry checks.
     * @return stdClass|null
     */
    public static function resolve(string $token, ?int $now = null): ?stdClass {
        global $DB;

        if (!self::is_enabled() || !preg_match("/\Asc_([A-Za-z0-9_-]{12})[a-f0-9]{32}\z/", $token, $matches)) {
            return null;
        }

        $issue = $DB->get_record("koperedashboard_attest_issue", [
            "tplid" => self::TEMPLATE_ID,
            "token" => $matches[1],
        ]);
        if (!$issue || !hash_equals($issue->token, $matches[1]) ||
                !hash_equals($issue->html, hash("sha256", $token))) {
            return null;
        }
        $now = $now ?? time();
        if ($issue->validuntil <= $now || $issue->timecreated > $now) {
            return null;
        }

        $user = $DB->get_record("user", ["id" => $issue->userid, "deleted" => 0, "suspended" => 0], "id");
        if (!$user || isguestuser($user->id)) {
            return null;
        }
        $courses = studentcard_helper::get_visible_enrolled_courses((int) $issue->userid);
        if (!isset($courses[$issue->courseid])) {
            return null;
        }

        return $issue;
    }

    /**
     * Revoke all student cards for a user, without changing issued attestations.
     *
     * @param int $userid Student ID.
     * @return void
     */
    public static function revoke(int $userid): void {
        global $DB;

        if (!studentcard_helper::can_view_user_card($userid)) {
            throw new moodle_exception("invalidaccess", "error");
        }

        $DB->set_field("koperedashboard_attest_issue", "validuntil", 0, [
            "tplid" => self::TEMPLATE_ID,
            "userid" => $userid,
        ]);
    }
}
