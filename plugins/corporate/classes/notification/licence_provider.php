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
 * Licence alerts and periodic scoped summaries.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\notification;

use koperedashboard_corporate\service\license_terms;
use stdClass;

/**
 * Evaluate licence conditions from allocation records rather than cached balances.
 */
final class licence_provider implements provider {
    /**
     * Read a bounded list of owned lot IDs, or the single summary candidate.
     *
     * @param stdClass $rule Rule configuration.
     * @param int $limit Candidate limit.
     * @return array
     */
    public function candidates(stdClass $rule, int $limit): array {
        global $DB;
        if ($rule->rulekey === "summary") {
            return $rule->cursorid ? [] : [(object)["id" => $rule->companyid]];
        }
        return $DB->get_records_select("koperedashboard_corp_license", "companyid = :companyid AND id > :cursorid",
            ["companyid" => $rule->companyid, "cursorid" => $rule->cursorid], "id ASC", "id", 0, $limit);
    }

    /**
     * Produce generic manager alerts after checking both owner and recipient.
     *
     * @param stdClass $rule Rule configuration.
     * @param stdClass $candidate Candidate.
     * @param int $now Current time.
     * @return iterable
     */
    public function notices(stdClass $rule, stdClass $candidate, int $now): iterable {
        global $DB;
        $access = new recipient_access();
        if (!$access->owner($rule)) {
            return;
        }
        $bucket = (int)floor($now / (DAYSECS * $rule->intervaldays));
        if ($rule->rulekey === "summary") {
            foreach ($access->managers($rule) as $userid) {
                $count = $this->summary($rule, $userid);
                if ($count !== null) {
                    yield ["userid" => $userid, "audience" => "manager", "courseid" => 0, "catalogid" => 0,
                        "occurrence" => "summary:" . $bucket, "count" => $count];
                }
            }
            return;
        }
        $lot = $DB->get_record("koperedashboard_corp_license",
            ["id" => $candidate->id, "companyid" => $rule->companyid, "status" => 1]);
        $course = $lot ? $access->course((int)$rule->companyid, (int)$lot->catalogid) : false;
        if (!$course || !$access->native_manager($course, (int)$rule->ownerid, $rule->rulekey)
                || !$this->matches($rule, $lot, $now)) {
            return;
        }
        foreach ($access->managers($rule) as $userid) {
            if ($access->native_manager($course, $userid, $rule->rulekey)) {
                yield ["userid" => $userid, "audience" => "manager", "courseid" => 0, "catalogid" => (int)$lot->catalogid,
                    "occurrence" => "manager:" . $bucket, "count" => null];
            }
        }
    }

    /**
     * Evaluate dates and low availability; invalid balances are not represented as valid.
     *
     * @param stdClass $rule Rule.
     * @param stdClass $lot Lot.
     * @param int $now Time.
     * @return bool
     */
    private function matches(stdClass $rule, stdClass $lot, int $now): bool {
        global $DB;
        $window = $rule->threshold * DAYSECS;
        if ($rule->rulekey === "expiring") {
            return $lot->validuntil > $now && $lot->validuntil <= $now + $window;
        }
        if ($rule->rulekey === "expired") {
            return $lot->validuntil > 0 && $lot->validuntil <= $now && $lot->validuntil > $now - $window;
        }
        if ($lot->unlimited || $lot->quantity <= 0) {
            return false;
        }
        $records = $DB->get_recordset("koperedashboard_corp_alloc", ["licenseid" => $lot->id], "", "id,units,status");
        try {
            $balance = license_terms::availability($lot, $records, $now, true);
            return $balance["valid"] && !$balance["overcommitted"]
                && $balance["available"] * 100 <= $lot->quantity * $rule->threshold;
        } catch (\moodle_exception $exception) {
            return false;
        } finally {
            $records->close();
        }
    }

    /**
     * Count only active lots in courses visible to both authorizing owner and recipient.
     *
     * @param stdClass $rule Rule.
     * @param int $userid Recipient.
     * @return int|null
     */
    private function summary(stdClass $rule, int $userid): ?int {
        global $DB;
        $courses = $DB->get_records("koperedashboard_corp_course", ["companyid" => $rule->companyid, "status" => 1],
            "id ASC", "id", 0, 251);
        if (count($courses) > 250) {
            return null;
        }
        $access = new recipient_access();
        $count = 0;
        $visible = false;
        foreach ($courses as $link) {
            $course = $access->course((int)$rule->companyid, (int)$link->id);
            if ($course && $access->native_manager($course, (int)$rule->ownerid, "summary")
                    && $access->native_manager($course, $userid, "summary")) {
                $visible = true;
                $count += $DB->count_records("koperedashboard_corp_license",
                    ["companyid" => $rule->companyid, "catalogid" => $link->id, "status" => 1]);
            }
        }
        return $visible ? $count : null;
    }
}
