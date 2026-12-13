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
 * Bounded unattended notification dispatch.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use koperedashboard_corporate\notification\message_sender;
use koperedashboard_corporate\notification\recipient_access;
use koperedashboard_corporate\notification\registry;
use koperedashboard_corporate\notification\rules;
use koperedashboard_corporate\repository\notification_repository;
use local_kopere_dashboard\api\subplugin_manager;
use stdClass;

/**
 * Serialize cron runs, reserve each occurrence before sending, and never replay uncertain outcomes.
 */
final class notification_service {
    /** @var callable Sender, injectable for tests without external delivery. */
    private $sender;

    /**
     * Initialize the native sender or a test double.
     *
     * @param callable|null $sender Sender.
     */
    public function __construct(?callable $sender = null) {
        $this->sender = $sender ?? [new message_sender(), "send"];
    }

    /**
     * Process bounded batches with round-robin fairness across enabled rules.
     *
     * @param int $now Current time.
     * @return int Number of attempts.
     */
    public function run(int $now): int {
        global $DB;
        if (!subplugin_manager::is_plugin_enabled("koperedashboard_corporate")) {
            return 0;
        }
        $factory = \core\lock\lock_config::get_lock_factory("koperedashboard_corporate");
        $lock = $factory->get_lock("notification-cron", 0);
        if (!$lock) {
            return 0;
        }
        $attempts = 0;
        try {
            $records = $DB->get_records("koperedashboard_corp_notify", ["enabled" => 1],
                "lastscan ASC, id ASC", "*", 0, 10);
            foreach ($records as $rule) {
                if ($attempts >= 50) {
                    break;
                }
                try {
                    $attempts += $this->process($rule, $now, 50 - $attempts);
                } catch (\Throwable $exception) {
                    // Do not log exception content: message processors may include personal data.
                    mtrace("Corporate notification processing stopped after a rule error.");
                    // Rotate the failing rule on the next invocation without advancing its cursor.
                    $DB->set_field_select("koperedashboard_corp_notify", "lastscan", $now,
                        "id = :id AND timemodified = :modified", ["id" => $rule->id, "modified" => $rule->timemodified]);
                    break;
                }
            }
            return $attempts;
        } finally {
            $lock->release();
        }
    }

    /**
     * Process ten candidate IDs, retaining the cursor when a lock or budget interrupts work.
     *
     * @param stdClass $rule Rule snapshot.
     * @param int $now Current time.
     * @param int $budget Remaining attempts.
     * @return int
     */
    private function process(stdClass $rule, int $now, int $budget): int {
        global $DB;
        if (!isset(rules::DEFINITIONS[$rule->rulekey])) {
            $DB->set_field("koperedashboard_corp_notify", "lastscan", $now, ["id" => $rule->id]);
            return 0;
        }
        $provider = (new registry())->get($rule->rulekey);
        $access = new recipient_access();
        $candidates = $access->owner($rule) ? $provider->candidates($rule, 10) : [];
        $attempts = 0;
        $cursor = (int)$rule->cursorid;
        $complete = true;
        foreach ($candidates as $candidate) {
            $lock = \core\lock\lock_config::get_lock_factory("koperedashboard_corporate")->get_lock("companies", 0);
            if (!$lock) {
                $complete = false;
                break;
            }
            try {
                $fresh = $DB->get_record("koperedashboard_corp_notify", ["id" => $rule->id, "enabled" => 1]);
                if (!$fresh || (int)$fresh->timemodified !== (int)$rule->timemodified || !$access->owner($fresh)) {
                    $complete = false;
                    break;
                }
                foreach ($provider->notices($fresh, $candidate, $now) as $notice) {
                    if ($attempts >= $budget) {
                        $complete = false;
                        break;
                    }
                    if ($this->deliver($fresh, $notice, $now)) {
                        $attempts++;
                    }
                }
                if (!$complete) {
                    break;
                }
                $cursor = (int)$candidate->id;
            } finally {
                $lock->release();
            }
        }
        // Do not overwrite a concurrent rule edit or privacy erasure.
        $lock = \core\lock\lock_config::get_lock_factory("koperedashboard_corporate")->get_lock("companies", 0);
        if ($lock) {
            try {
                if ($DB->record_exists("koperedashboard_corp_notify",
                        ["id" => $rule->id, "timemodified" => $rule->timemodified, "enabled" => 1])) {
                    $DB->update_record("koperedashboard_corp_notify", (object)["id" => $rule->id,
                        "cursorid" => $complete && count($candidates) < 10 ? 0 : $cursor, "lastscan" => $now]);
                }
            } finally {
                $lock->release();
            }
        }
        return $attempts;
    }

    /**
     * Reserve and attempt one candidate. False and uncertain outcomes are terminal for this occurrence.
     *
     * @param stdClass $rule Current rule.
     * @param array $notice Authorized candidate.
     * @param int $now Current time.
     * @return bool Whether an attempt was reserved.
     */
    private function deliver(stdClass $rule, array $notice, int $now): bool {
        $access = new recipient_access();
        $user = $access->user((int)$notice["userid"]);
        if (!$user || !$access->owner($rule) || ($notice["audience"] === "manager"
                && !$access->manager((int)$rule->companyid, (int)$user->id, rules::get($rule->rulekey)[0]))) {
            return false;
        }
        if (!empty($notice["catalogid"])) {
            global $DB;
            $course = $access->course((int)$rule->companyid, (int)$notice["catalogid"]);
            if (!$course || !$access->native_manager($course, (int)$rule->ownerid, $rule->rulekey)) {
                return false;
            }
            if ($notice["audience"] === "manager") {
                if (!$access->native_manager($course, (int)$user->id, $rule->rulekey)) {
                    return false;
                }
            } else {
                $binding = $DB->get_record("koperedashboard_corp_enrol", [
                    "id" => $notice["bindingid"], "companyid" => $rule->companyid,
                    "catalogid" => $notice["catalogid"], "userid" => $user->id,
                ]);
                if (!$binding || (int)$course->id !== $notice["courseid"]
                        || !(new \koperedashboard_corporate\notification\binding_access())->active($binding, $course)) {
                    return false;
                }
            }
        }
        $repo = new notification_repository();
        $id = $repo->reserve($rule, $notice, $now);
        if (!$id) {
            return false;
        }
        // Reservation has already been committed. No transaction wraps a network-facing message processor.
        try {
            $status = ($this->sender)($rule, $notice, $user)
                ? notification_repository::ACCEPTED : notification_repository::DECLINED;
        } catch (\Throwable $exception) {
            $status = notification_repository::UNCERTAIN;
        }
        $repo->outcome($id, $status, max($now, time()));
        return true;
    }
}
