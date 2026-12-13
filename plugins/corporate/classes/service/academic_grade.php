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
 * Read authorized individual gradebook items.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use context_course;
use context_module;
use koperedashboard_corporate\access\company_access;

/**
 * Return only visible module grades; never expose course totals that may include hidden items.
 */
final class academic_grade {
    /**
     * Require the independent corporate permission and native grade report permissions.
     *
     * @param int $companyid Company.
     * @param int $courseid Course.
     * @return bool
     */
    public function allowed(int $companyid, int $courseid): bool {
        $context = context_course::instance($courseid);
        return (new company_access())->can_manage($companyid, "viewgrades")
            && has_capability("moodle/grade:viewall", $context)
            && has_capability("gradereport/user:view", $context);
    }

    /**
     * Read grade values for the already scoped participant and allowed modules.
     *
     * @param int $companyid Company.
     * @param int $courseid Course.
     * @param int $userid User.
     * @param array $modules Visible module info keyed by ID.
     * @return array
     */
    public function values(int $companyid, int $courseid, int $userid, array $modules): array {
        global $CFG;
        require_once($CFG->libdir . "/gradelib.php");
        if (!$this->allowed($companyid, $courseid)) {
            return [];
        }
        // Recheck participant and scope even if called outside the page service.
        global $DB;
        $repo = new \koperedashboard_corporate\repository\progress_repository();
        $catalogid = (int)$DB->get_field("koperedashboard_corp_course", "id",
            ["companyid" => $companyid, "courseid" => $courseid]);
        if (!$catalogid || !$repo->participants($companyid, $catalogid, 0, "", 0, $userid)["total"]) {
            throw new \moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $actor = get_fast_modinfo($courseid)->get_cms();
        $student = get_fast_modinfo($courseid, $userid)->get_cms();
        $visibility = new academic_visibility();
        $byinstance = [];
        foreach ($modules as $cmid => $unused) {
            if (isset($actor[$cmid], $student[$cmid]) && $visibility->activity($actor[$cmid], $student[$cmid], $userid)
                    && has_capability("moodle/grade:viewall", context_module::instance($cmid))) {
                $cm = $actor[$cmid];
                $byinstance[$cm->modname . ":" . $cm->instance] = $cm;
            }
        }
        $result = [];
        foreach (\grade_item::fetch_all(["courseid" => $courseid, "itemtype" => "mod"]) ?: [] as $item) {
            $cm = $byinstance[$item->itemmodule . ":" . $item->iteminstance] ?? null;
            if (!$cm || $item->is_hidden() || $item->needsupdate || !empty($item->calculation)
                    || !in_array((int)$item->gradetype, [GRADE_TYPE_VALUE, GRADE_TYPE_SCALE], true)) {
                continue;
            }
            $grade = \grade_grade::fetch(["itemid" => $item->id, "userid" => $userid]);
            if ($grade && $grade->is_hidden()) {
                continue;
            }
            $value = $grade && $grade->finalgrade !== null
                ? grade_format_gradevalue((float)$grade->finalgrade, $item) : null;
            $result[] = ["name" => $cm->get_formatted_name(), "item" => $item->get_name(false, false),
                "value" => $value, "available" => $value !== null];
        }
        return $result;
    }
}
