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
 * Native read-only academic notice conditions.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\notification;

use context_module;
use koperedashboard_corporate\certificate\certificatebeautiful_provider;
use stdClass;

/**
 * Check only mutually visible academic data for the configuring manager and the actual student.
 */
final class academic_conditions {
    /**
     * Return an occurrence identifier, or null if the condition is not safe or not due.
     *
     * @param stdClass $rule Configuration.
     * @param stdClass $binding Binding.
     * @param stdClass $course Course.
     * @param int $now Current time.
     * @return string|null
     */
    public function occurrence(stdClass $rule, stdClass $binding, stdClass $course, int $now): ?string {
        global $CFG, $DB;
        require_once($CFG->libdir . "/completionlib.php");
        $userid = (int)$binding->userid;
        $bucket = (int)floor($now / ($rule->intervaldays * DAYSECS));
        if ($rule->rulekey === "inactive") {
            $last = (int)$DB->get_field("user_lastaccess", "timeaccess", ["userid" => $userid, "courseid" => $course->id]);
            return \koperedashboard_corporate\service\inactivity::is_due($last, (int)$binding->timecreated, $now,
                (int)$rule->threshold) ? "inactive:" . $bucket : null;
        }
        $student = get_fast_modinfo($course, $userid)->get_cms();
        $manager = get_fast_modinfo($course, (int)$rule->ownerid)->get_cms();
        if ($rule->rulekey === "certificate") {
            return $this->certificate($rule, $binding, $course, $student, $manager, $now);
        }
        $completion = new \completion_info($course);
        if (!$completion->is_enabled() || !$completion->is_tracked_user($userid)) {
            return null;
        }
        $restricted = false;
        $pending = false;
        foreach ($student as $id => $cm) {
            if (!$completion->is_enabled($cm)) {
                continue;
            }
            if (!isset($manager[$id]) || !$this->visible($cm, $manager[$id], (int)$rule->ownerid, $userid)) {
                $restricted = true;
                continue;
            }
            if (!\koperedashboard_corporate\service\completion_visibility::allowed($cm, $userid)) {
                $restricted = true;
                continue;
            }
            $state = (int)$completion->get_data($cm, false, $userid)->completionstate;
            if ($state === COMPLETION_COMPLETE_FAIL_HIDDEN) {
                $restricted = true;
                continue;
            }
            if ($state === COMPLETION_INCOMPLETE) {
                $pending = true;
            }
        }
        if ($rule->rulekey === "pending") {
            return $pending && max((int)$binding->timecreated, (int)$course->startdate) <= $now - $rule->threshold * DAYSECS
                ? "pending:" . $bucket : null;
        }
        if ($restricted || !$completion->has_criteria() || !$completion->is_course_complete($userid)) {
            return null;
        }
        foreach ($completion->get_criteria() as $criterion) {
            if (!in_array((int)$criterion->criteriatype, [COMPLETION_CRITERIA_TYPE_ACTIVITY,
                    COMPLETION_CRITERIA_TYPE_SELF, COMPLETION_CRITERIA_TYPE_ROLE,
                    COMPLETION_CRITERIA_TYPE_DATE, COMPLETION_CRITERIA_TYPE_DURATION], true)) {
                return null;
            }
        }
        $completed = (int)$DB->get_field("course_completions", "timecompleted", ["course" => $course->id, "userid" => $userid]);
        return $completed >= max((int)$binding->timecreated, $now - $rule->threshold * DAYSECS)
            && $completed <= $now ? "completed:" . $completed : null;
    }

    /**
     * Apply explicit user module visibility and conservative group checks.
     *
     * @param \cm_info $student Student module info.
     * @param \cm_info $manager Manager module info.
     * @param int $ownerid Configuring manager.
     * @param int $userid Student.
     * @return bool
     */
    private function visible(\cm_info $student, \cm_info $manager, int $ownerid, int $userid): bool {
        global $CFG, $DB;
        require_once($CFG->dirroot . "/group/lib.php");
        if (!$student->visible || !$student->uservisible || !$manager->visible || !$manager->uservisible
                || $student->deletioninprogress) {
            return false;
        }
        if (groups_get_activity_groupmode($student) !== SEPARATEGROUPS) {
            return true;
        }
        if (!has_capability("moodle/site:accessallgroups", context_module::instance($student->id), $ownerid)) {
            return false;
        }
        $params = ["courseid" => $student->course, "userid" => $userid];
        $join = "";
        if ($student->groupingid) {
            $join = " JOIN {groupings_groups} gg ON gg.groupid = g.id AND gg.groupingid = :groupingid";
            $params["groupingid"] = $student->groupingid;
        }
        return $DB->record_exists_sql("SELECT gm.id FROM {groups_members} gm JOIN {groups} g ON g.id = gm.groupid"
            . $join . " WHERE g.courseid = :courseid AND gm.userid = :userid", $params);
    }

    /**
     * Detect existing current certificate originals without generating them.
     *
     * @param stdClass $rule Rule.
     * @param stdClass $binding Binding.
     * @param stdClass $course Course.
     * @param array $student Student modules.
     * @param array $manager Manager modules.
     * @param int $now Time.
     * @return string|null
     */
    private function certificate(stdClass $rule, stdClass $binding, stdClass $course,
            array $student, array $manager, int $now): ?string {
        $provider = new certificatebeautiful_provider();
        if (!$provider->available()) {
            return null;
        }
        $ids = [];
        $userid = (int)$binding->userid;
        foreach ($student as $id => $cm) {
            if ($cm->modname === "certificatebeautiful" && isset($manager[$id])
                    && $this->visible($cm, $manager[$id], (int)$rule->ownerid, $userid)
                    && has_capability("mod/certificatebeautiful:viewreport", context_module::instance($id), $rule->ownerid)) {
                $ids[] = $id;
            }
        }
        // Prefer a bounded set; never issue an unverified notification for an oversized course.
        if (!$ids || count($ids) > 100) {
            return null;
        }
        foreach ($provider->issues((int)$course->id, [$userid], $ids,
                max((int)$binding->timecreated, $now - $rule->threshold * DAYSECS), $now + 1) as $issue) {
            if (\mod_certificatebeautiful\access_manager::can_view_issue($issue, context_module::instance($issue->cmid), $userid)
                    && $provider->document($issue)) {
                return "certificate:" . $issue->id;
            }
        }
        return null;
    }
}
