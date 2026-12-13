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
 * Scoped course catalogue queries.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\repository;

use core_course_category;
use koperedashboard_corporate\access\company_access;
use moodle_exception;
use stdClass;

/**
 * Query course metadata only, enforcing native category and course visibility.
 */
final class catalog_repository {
    /**
     * Verify native visibility, including category ancestry.
     *
     * @param stdClass $course Course record.
     * @return bool
     */
    public function visible(stdClass $course): bool {
        if ((int)$course->id === SITEID || empty($course->category)) {
            return false;
        }
        $category = core_course_category::get($course->category, IGNORE_MISSING, false);
        if (!$category || !core_course_category::can_view_course_info($course)) {
            return false;
        }
        foreach ($category->get_parents() as $parentid) {
            if (!core_course_category::get($parentid, IGNORE_MISSING, false)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Check visibility of a scoped catalogue row by its identifier.
     *
     * @param int $companyid Company identifier.
     * @param int $linkid Catalogue row identifier.
     * @return bool
     */
    public function visible_link(int $companyid, int $linkid): bool {
        global $DB;
        $access = new company_access();
        if (!$access->can_manage($companyid, "managecatalog")) {
            return false;
        }
        $course = $DB->get_record_sql("SELECT c.id, c.category, c.visible
            FROM {koperedashboard_corp_course} l JOIN {course} c ON c.id = l.courseid
            WHERE l.id = :linkid AND l.companyid = :companyid", ["linkid" => $linkid, "companyid" => $companyid]);
        return $course && $this->visible($course);
    }

    /**
     * Search linked courses or discover new courses for global administrators.
     * Count and paginate after native access checks to avoid hidden course count disclosure.
     *
     * @param int $companyid Company identifier.
     * @param string $query Name or category search.
     * @param int $status -2 unlinked, -1 all linked, 0 inactive, 1 active.
     * @param int $categoryid Category filter (0 all).
     * @param int $offset Pagination offset.
     * @return array
     */
    public function search(int $companyid, string $query, int $status, int $categoryid, int $offset): array {
        global $DB;
        $access = new company_access();
        $access->require_permission($companyid, "managecatalog");
        if (!in_array($status, [-2, -1, 0, 1], true) || ($status === -2 && !$access->is_global_manager())) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $params = ["companyid" => $companyid, "siteid" => SITEID];
        $where = ["c.id <> :siteid"];
        if ($status === -2) {
            $where[] = "l.id IS NULL";
        } else {
            $where[] = "l.id IS NOT NULL";
            if ($status >= 0) {
                $where[] = "l.status = :status";
                $params["status"] = $status;
            }
        }
        if ($query !== "") {
            $like = "%" . $DB->sql_like_escape(trim($query)) . "%";
            $where[] = "(" . $DB->sql_like("c.fullname", ":fullname", false)
                . " OR " . $DB->sql_like("c.shortname", ":shortname", false)
                . " OR " . $DB->sql_like("cc.name", ":categoryname", false) . ")";
            $params += ["fullname" => $like, "shortname" => $like, "categoryname" => $like];
        }
        if ($categoryid > 0) {
            $where[] = "c.category = :categoryid";
            $params["categoryid"] = $categoryid;
        }
        $sql = "SELECT c.id, c.fullname, c.shortname, c.category, c.visible, cc.name AS categoryname,
                       l.id AS linkid, l.status AS linkstatus
                  FROM {course} c JOIN {course_categories} cc ON cc.id = c.category
             LEFT JOIN {koperedashboard_corp_course} l ON l.courseid = c.id AND l.companyid = :companyid
                 WHERE " . implode(" AND ", $where) . " ORDER BY c.fullname, c.id";
        $records = $DB->get_recordset_sql($sql, $params);
        $total = 0;
        $rows = [];
        $categories = [];
        try {
            foreach ($records as $course) {
                if (!$this->visible($course)) {
                    continue;
                }
                $categories[$course->category] = $course->categoryname;
                if ($total >= max(0, $offset) && count($rows) < 25) {
                    $rows[] = $course;
                }
                $total++;
            }
        } finally {
            $records->close();
        }
        return ["total" => $total, "records" => $rows, "categories" => $categories];
    }
}
