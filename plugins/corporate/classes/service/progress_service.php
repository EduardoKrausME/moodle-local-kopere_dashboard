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
 * Read-only academic progress service.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use context_course;
use koperedashboard_corporate\repository\progress_repository;
use moodle_exception;
use stdClass;

/**
 * Read native completion for authorized participants without modifying academic records.
 */
final class progress_service {
    /**
     * Read a page of participants and its academic summary.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue link.
     * @param int $classid Optional class.
     * @param string $query Name search.
     * @param int $offset Page offset.
     * @param int $days Inactivity horizon.
     * @return array
     */
    public function page(int $companyid, int $catalogid, int $classid, string $query, int $offset, int $days): array {
        global $CFG;
        require_once($CFG->libdir . "/completionlib.php");
        if (!in_array($days, [7, 30, 90], true)) {
            throw new moodle_exception("invalidfield", "koperedashboard_corporate");
        }
        $repo = new progress_repository();
        $course = $repo->course($companyid, $catalogid);
        $participants = $repo->participants($companyid, $catalogid, $classid, $query, $offset);
        $rows = [];
        $summary = ["measured" => 0, "progresssum" => 0, "complete" => 0, "completionknown" => 0,
            "inactive" => 0, "accessknown" => 0];
        $now = time();
        foreach ($participants["records"] as $participant) {
            $row = $this->read($course, $participant, false, $now, $days);
            $rows[] = $row;
            if ($row["progress"] !== null) {
                $summary["measured"]++;
                $summary["progresssum"] += $row["progress"];
            }
            if ($row["coursecomplete"] !== null) {
                $summary["completionknown"]++;
                $summary["complete"] += (int)$row["coursecomplete"];
            }
            if ($row["accessknown"]) {
                $summary["accessknown"]++;
                $summary["inactive"] += (int)$row["inactive"];
            }
        }
        $summary["average"] = $summary["measured"] ? (int)round($summary["progresssum"] / $summary["measured"]) : null;
        unset($summary["progresssum"]);
        return ["total" => $participants["total"], "rows" => $rows, "summary" => $summary];
    }

    /**
     * Consolidate authorized user-course records across the selected course or whole company.
     * Refuse oversized interactive reports rather than publish partial metrics as complete.
     *
     * @param int $companyid Company.
     * @param int $catalogid Optional course.
     * @param int $classid Optional class.
     * @param string $query Participant name.
     * @param int $days Inactivity horizon.
     * @return array
     */
    public function consolidated(int $companyid, int $catalogid, int $classid, string $query, int $days): array {
        global $CFG;
        require_once($CFG->libdir . "/completionlib.php");
        if (!in_array($days, [7, 30, 90], true) || ($classid && !$catalogid)) {
            throw new moodle_exception("invalidfield", "koperedashboard_corporate");
        }
        $repo = new progress_repository();
        $courses = $repo->courses($companyid);
        if ($catalogid && !isset($courses[$catalogid])) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $links = $catalogid ? [$catalogid] : array_keys($courses);
        $summary = ["measured" => 0, "complete" => 0, "completionknown" => 0,
            "inactive" => 0, "accessknown" => 0, "total" => 0, "limited" => false, "average" => null];
        foreach ($links as $link) {
            $summary["total"] += $repo->participants($companyid, $link, $classid, $query, 0)["total"];
            if ($summary["total"] > 250) {
                return ["limited" => true];
            }
        }
        $sum = 0;
        $scanned = 0;
        $now = time();
        foreach ($links as $link) {
            $course = $repo->course($companyid, $link);
            for ($offset = 0;; $offset += 25) {
                $batch = $repo->participants($companyid, $link, $classid, $query, $offset)["records"];
                foreach ($batch as $participant) {
                    if (++$scanned > 250) {
                        return ["limited" => true];
                    }
                    $row = $this->read($course, $participant, false, $now, $days);
                    if ($row["progress"] !== null) {
                        $summary["measured"]++;
                        $sum += $row["progress"];
                    }
                    if ($row["coursecomplete"] !== null) {
                        $summary["completionknown"]++;
                        $summary["complete"] += (int)$row["coursecomplete"];
                    }
                    if ($row["accessknown"]) {
                        $summary["accessknown"]++;
                        $summary["inactive"] += (int)$row["inactive"];
                    }
                }
                if (count($batch) < 25) {
                    break;
                }
            }
        }
        $summary["total"] = $scanned;
        $summary["average"] = $summary["measured"] ? (int)round($sum / $summary["measured"]) : null;
        return $summary;
    }

    /**
     * Resolve an individual authorized participant, then read academic details.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue link.
     * @param int $userid Participant.
     * @return array
     */
    public function individual(int $companyid, int $catalogid, int $userid): array {
        global $CFG;
        require_once($CFG->libdir . "/completionlib.php");
        $repo = new progress_repository();
        $course = $repo->course($companyid, $catalogid);
        $records = $repo->participants($companyid, $catalogid, 0, "", 0, $userid)["records"];
        if (!$records || $userid <= 0) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $row = $this->read($course, reset($records), true, time(), 30);
        $grades = new academic_grade();
        $row["showgrades"] = $grades->allowed($companyid, (int)$course->id);
        $row["grades"] = $row["showgrades"] ? $grades->values($companyid, (int)$course->id, $userid, $row["modules"]) : [];
        unset($row["modules"]);
        return $row;
    }

    /**
     * Read one already scoped participant using native APIs.
     *
     * @param stdClass $course Course.
     * @param stdClass $participant Authorized participant.
     * @param bool $detail Include activity names.
     * @param int $now Current time.
     * @param int $days Inactivity horizon.
     * @return array
     */
    private function read(stdClass $course, stdClass $participant, bool $detail, int $now, int $days): array {
        global $DB;
        $userid = (int)$participant->id;
        $context = context_course::instance($course->id);
        $completion = new \completion_info($course);
        $enabled = $completion->is_enabled() && $completion->is_tracked_user($userid);
        $actor = get_fast_modinfo($course)->get_cms();
        $student = get_fast_modinfo($course, $userid)->get_cms();
        $visibility = new academic_visibility();
        $modules = [];
        $activities = [];
        $complete = 0;
        $tracked = 0;
        $restricted = false;
        foreach ($actor as $cmid => $cm) {
            if (!isset($student[$cmid]) || !$visibility->activity($cm, $student[$cmid], $userid)) {
                $restricted = true;
                continue;
            }
            $modules[$cmid] = true;
            if (!$enabled || !$completion->is_enabled($cm)) {
                continue;
            }
            if (!completion_visibility::allowed($cm, $userid)) {
                $restricted = true;
                continue;
            }
            $data = $completion->get_data($cm, false, $userid);
            if ((int)$data->completionstate === COMPLETION_COMPLETE_FAIL_HIDDEN) {
                $restricted = true;
                continue;
            }
            $done = in_array((int)$data->completionstate,
                [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS, COMPLETION_COMPLETE_FAIL], true);
            $tracked++;
            $complete += (int)$done;
            if ($detail) {
                $activities[] = ["name" => $cm->get_formatted_name(), "complete" => $done];
            }
        }
        $coursecomplete = null;
        // A completion criterion may reveal a hidden grade or another course.
        $safecriteria = true;
        if ($enabled) {
            foreach ($completion->get_criteria() as $criterion) {
                if (!in_array((int)$criterion->criteriatype, [COMPLETION_CRITERIA_TYPE_ACTIVITY,
                        COMPLETION_CRITERIA_TYPE_SELF, COMPLETION_CRITERIA_TYPE_ROLE,
                        COMPLETION_CRITERIA_TYPE_DATE, COMPLETION_CRITERIA_TYPE_DURATION], true)) {
                    $safecriteria = false;
                    break;
                }
            }
        }
        if ($enabled && !$restricted && $safecriteria && $completion->has_criteria()
                && has_capability("report/completion:view", $context)) {
            $coursecomplete = $completion->is_course_complete($userid);
        }
        // Last access is personal data, so require the hidden user fields permission even if currently visible.
        $accessknown = has_capability("moodle/course:viewhiddenuserfields", $context);
        $lastaccess = $accessknown ? (int)$DB->get_field("user_lastaccess", "timeaccess",
            ["userid" => $userid, "courseid" => $course->id]) : null;
        return [
            "userid" => $userid, "name" => fullname($participant, has_capability("moodle/site:viewfullnames", $context)),
            "classname" => $participant->classname, "progress" => $tracked ? (int)round(100 * $complete / $tracked) : null,
            "complete" => $complete, "pending" => $tracked - $complete, "tracked" => $tracked,
            "coursecomplete" => $coursecomplete, "accessknown" => $accessknown, "lastaccess" => $lastaccess,
            "inactive" => $accessknown && inactivity::is_due((int)$lastaccess, (int)$participant->bindingcreated, $now, $days),
            "activities" => $activities, "modules" => $detail ? $modules : [],
        ];
    }
}
