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
 * Attestation and student card token validation provider.
 *
 * @package    koperedashboard_attest
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_attest;

use core_user;
use koperedashboard_attest\service\studentcard_token;
use local_kopere_dashboard\api\subplugin_manager;
use local_kopere_dashboard\util\userdate;

/**
 * Public token validation provider for the attest subplugin.
 */
class validation {
    /**
     * Resolve the document before looking up any personal data.
     *
     * @param string $token Public validation token.
     * @return \stdClass|null
     */
    public static function resolve_issue(string $token): ?\stdClass {
        global $DB;

        if (!subplugin_manager::is_plugin_enabled("attest")) {
            return null;
        }
        if (str_starts_with($token, "sc_")) {
            return studentcard_token::resolve($token);
        }

        // Existing attestation PDFs have a random, persisted 12-character token.
        if (!preg_match("/\A[A-Za-z0-9]{12}\z/", $token)) {
            return null;
        }
        $issue = $DB->get_record("koperedashboard_attest_issue", ["token" => $token]);
        if (!$issue || (int) $issue->tplid <= 0 || !hash_equals($issue->token, $token) ||
                $issue->validuntil <= time() || $issue->timecreated > time()) {
            return null;
        }

        return $issue;
    }

    /**
     * Validate and render an attestation or student card token.
     *
     * @param string $token Public validation token.
     * @return bool True if a valid document was rendered.
     */
    public static function validate(string $token): bool {
        global $DB, $OUTPUT, $PAGE;

        $issue = self::resolve_issue($token);
        if (!$issue) {
            return false;
        }

        $user = core_user::get_user($issue->userid);
        $course = $DB->get_record("course", ["id" => $issue->courseid], "id, fullname");
        if (!$user || $user->deleted || $user->suspended || !$course || isguestuser($user->id)) {
            return false;
        }

        $PAGE->set_title(get_string("verify_title", "koperedashboard_attest"));
        $PAGE->set_cacheable(false);
        header("Referrer-Policy: no-referrer");
        header("X-Robots-Tag: noindex, nofollow");

        echo $OUTPUT->header();
        echo $OUTPUT->render_from_template("koperedashboard_attest/verify", [
            "coursename" => format_string($course->fullname),
            "username" => fullname($user),
            "created" => userdate::format($issue->timecreated),
            "validuntil" => userdate::format($issue->validuntil),
            "htmlsha1" => $issue->htmlsha1,
        ]);
        echo $OUTPUT->footer();

        return true;
    }
}
