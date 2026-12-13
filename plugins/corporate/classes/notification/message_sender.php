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
 * Native Moodle message delivery.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\notification;

use stdClass;

/**
 * Send generic rule messages in the actual recipient's language using native message preferences.
 */
final class message_sender {
    /**
     * Submit one notification to Moodle, not directly to email.
     *
     * @param stdClass $rule Rule.
     * @param array $notice Authorized notice.
     * @param stdClass $user Recipient.
     * @return bool
     */
    public function send(stdClass $rule, array $notice, stdClass $user): bool {
        global $CFG;
        require_once($CFG->libdir . "/messagelib.php");
        $strings = get_string_manager();
        $component = "koperedashboard_corporate";
        $lang = $user->lang ?: $CFG->lang;
        $subject = $strings->get_string("notification_subject", $component, null, $lang);
        $body = $strings->get_string("notice_" . $rule->rulekey, $component, $notice["count"], $lang);
        $message = new \core\message\message();
        $message->component = $component;
        $message->name = $notice["audience"] === "manager" ? "manager_notice" : "student_notice";
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $subject;
        $message->fullmessage = $body;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = "";
        $message->smallmessage = $body;
        $message->notification = 1;
        $message->courseid = $notice["courseid"] ?: SITEID;
        $message->contexturl = $notice["audience"] === "manager"
            ? new \moodle_url("/local/kopere_dashboard/plugins/corporate/dashboard.php", ["companyid" => $rule->companyid])
            : new \moodle_url("/course/view.php", ["id" => $notice["courseid"]]);
        $message->contexturlname = $strings->get_string("notification_open", $component, null, $lang);
        return (bool)message_send($message);
    }
}
