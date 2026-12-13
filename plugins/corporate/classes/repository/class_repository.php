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
 * Scoped class and catalogue queries.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\repository;

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\access\operational_access;
use moodle_exception;
use stdClass;

/**
 * Authorize every class read independently of catalogue management rights.
 */
final class class_repository {
    /**
     * Resolve a visible catalogue link within the company.
     *
     * @param int $companyid Company identifier.
     * @param int $catalogid Catalogue identifier.
     * @return stdClass
     */
    public function catalog(int $companyid, int $catalogid): stdClass {
        global $DB;
        (new company_access())->require_permission($companyid, "manageclasses");
        $course = $DB->get_record_sql("SELECT c.id, c.fullname, c.category, c.visible,
                l.id AS catalogid, l.status AS catalogstatus, co.status AS companystatus
            FROM {koperedashboard_corp_course} l
            JOIN {course} c ON c.id = l.courseid
            JOIN {koperedashboard_corp_company} co ON co.id = l.companyid
            WHERE l.id = :catalogid AND l.companyid = :companyid",
            ["catalogid" => $catalogid, "companyid" => $companyid]);
        if (!$course || !(new catalog_repository())->visible($course)
                || !operational_access::allowed((int)$course->id, "manageclasses")) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        return $course;
    }

    /**
     * Return one scoped class.
     *
     * @param int $companyid Company identifier.
     * @param int $id Class identifier.
     * @return stdClass
     */
    public function get(int $companyid, int $id): stdClass {
        global $DB;
        (new company_access())->require_permission($companyid, "manageclasses");
        $record = $DB->get_record("koperedashboard_corp_class", ["id" => $id, "companyid" => $companyid]);
        if (!$record) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $this->catalog($companyid, (int)$record->catalogid);
        return $record;
    }

    /**
     * Return visible course choices for the company.
     *
     * @param int $companyid Company identifier.
     * @return array
     */
    public function courses(int $companyid): array {
        global $DB;
        (new company_access())->require_permission($companyid, "manageclasses");
        $records = $DB->get_recordset_sql("SELECT l.id AS linkid, c.id, c.fullname, c.category, c.visible
            FROM {koperedashboard_corp_course} l JOIN {course} c ON c.id = l.courseid
            WHERE l.companyid = :companyid ORDER BY c.fullname, l.id", ["companyid" => $companyid]);
        $options = [];
        $catalog = new catalog_repository();
        try {
            foreach ($records as $course) {
                if ($catalog->visible($course) && operational_access::allowed((int)$course->id, "manageclasses")) {
                    $options[(int)$course->linkid] = format_string($course->fullname, true,
                        ["context" => \context_course::instance($course->id)]);
                }
            }
        } finally {
            $records->close();
        }
        return $options;
    }

    /**
     * Search and paginate classes within one authorized catalogue link.
     *
     * @param int $companyid Company identifier.
     * @param int $catalogid Catalogue identifier.
     * @param string $query Name or internal code.
     * @param int $status Status filter.
     * @param int $offset Offset.
     * @return array
     */
    public function search(int $companyid, int $catalogid, string $query, int $status, int $offset): array {
        global $DB;
        $this->catalog($companyid, $catalogid);
        $params = ["companyid" => $companyid, "catalogid" => $catalogid];
        $where = "companyid = :companyid AND catalogid = :catalogid";
        if ($status === 0 || $status === 1) {
            $where .= " AND status = :status";
            $params["status"] = $status;
        }
        if (trim($query) !== "") {
            $like = "%" . $DB->sql_like_escape(trim($query)) . "%";
            $where .= " AND (" . $DB->sql_like("name", ":name", false) . " OR "
                . $DB->sql_like("idnumber", ":code", false) . ")";
            $params += ["name" => $like, "code" => $like];
        }
        return [
            "total" => $DB->count_records_select("koperedashboard_corp_class", $where, $params),
            "records" => $DB->get_records_select("koperedashboard_corp_class", $where, $params,
                "name ASC, id ASC", "*", max(0, $offset), 25),
        ];
    }
}
