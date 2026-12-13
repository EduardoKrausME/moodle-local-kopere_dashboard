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
 * Class, academic and reconciliation notices.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\notification;

use stdClass;

/**
 * Evaluate bounded corporate bindings and notify only eligible students or authorized managers.
 */
final class participant_provider implements provider {
    /**
     * Select a bounded keyset page of company binding IDs.
     *
     * @param stdClass $rule Rule.
     * @param int $limit Page size.
     * @return array
     */
    public function candidates(stdClass $rule, int $limit): array {
        global $DB;
        $where = "companyid = :companyid AND id > :cursorid";
        if ($rule->rulekey !== "inconsistent") {
            $where .= " AND status = 1";
        }
        return $DB->get_records_select("koperedashboard_corp_enrol", $where,
            ["companyid" => $rule->companyid, "cursorid" => $rule->cursorid], "id ASC", "id", 0, $limit);
    }

    /**
     * Resolve fresh ownership and visibility before producing a generic message candidate.
     *
     * @param stdClass $rule Rule.
     * @param stdClass $candidate Candidate identity.
     * @param int $now Current time.
     * @return iterable
     */
    public function notices(stdClass $rule, stdClass $candidate, int $now): iterable {
        global $DB;
        $access = new recipient_access();
        if (!$access->owner($rule)) {
            return;
        }
        $binding = $DB->get_record("koperedashboard_corp_enrol", ["id" => $candidate->id, "companyid" => $rule->companyid]);
        $course = $binding ? $access->course((int)$rule->companyid, (int)$binding->catalogid) : false;
        if (!$course || !$access->native_manager($course, (int)$rule->ownerid, $rule->rulekey)) {
            return;
        }
        $ownership = new binding_access();
        $bucket = (int)floor($now / ($rule->intervaldays * DAYSECS));
        if ($rule->rulekey === "inconsistent") {
            if ($ownership->consistent($binding, $course)) {
                return;
            }
            $occurrence = "inconsistent:" . $bucket;
        } else {
            $class = $ownership->active($binding, $course);
            if (!$class) {
                return;
            }
            $occurrence = $this->condition($rule, $binding, $course, $class, $now);
            if ($occurrence === null) {
                return;
            }
        }
        if ($rule->audience !== "student") {
            foreach ($access->managers($rule) as $userid) {
                if ($access->native_manager($course, $userid, $rule->rulekey)) {
                    yield ["userid" => $userid, "audience" => "manager", "courseid" => 0, "catalogid" => (int)$binding->catalogid,
                        "occurrence" => "manager:" . $bucket, "count" => null];
                }
            }
        }
        if ($rule->audience !== "manager" && $rule->rulekey !== "inconsistent") {
            yield ["userid" => (int)$binding->userid, "audience" => "student", "courseid" => (int)$course->id,
                "catalogid" => (int)$binding->catalogid, "bindingid" => (int)$binding->id,
                "occurrence" => $binding->id . ":" . $occurrence, "count" => null];
        }
    }

    /**
     * Evaluate class dates or the academic condition.
     *
     * @param stdClass $rule Rule.
     * @param stdClass $binding Binding.
     * @param stdClass $course Course.
     * @param stdClass $class Class.
     * @param int $now Current time.
     * @return string|null
     */
    private function condition(stdClass $rule, stdClass $binding, stdClass $course, stdClass $class, int $now): ?string {
        if (in_array($rule->rulekey, ["classstart", "classend"], true)) {
            $date = $rule->rulekey === "classstart" ? (int)$class->timestart : (int)$class->timeend;
            return $class->status && $date >= $now && $date <= $now + $rule->threshold * DAYSECS
                ? $class->id . ":" . $date : null;
        }
        return (new academic_conditions())->occurrence($rule, $binding, $course, $now);
    }
}
