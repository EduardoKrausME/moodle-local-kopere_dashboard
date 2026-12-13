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
 * Scoped corporate enrolment reads.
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
 * Resolve authorized course, class, member and enrolment identifiers.
 */
final class enrolment_repository {
    /**
     * Resolve a company catalogue link.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue link.
     * @return stdClass
     */
    public function catalog(int $companyid, int $catalogid): stdClass {
        global $DB;
        (new company_access())->require_permission($companyid, "manageenrolments");
        $course = $DB->get_record_sql("SELECT c.id, c.fullname, c.visible, c.category,
                l.status AS catalogstatus, co.status AS companystatus
            FROM {koperedashboard_corp_course} l JOIN {course} c ON c.id = l.courseid
            JOIN {koperedashboard_corp_company} co ON co.id = l.companyid
            WHERE l.id = :catalogid AND l.companyid = :companyid",
            ["catalogid" => $catalogid, "companyid" => $companyid]);
        if (!$course || !(new catalog_repository())->visible($course)
                || !operational_access::allowed((int)$course->id, "manageenrolments")) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        return $course;
    }

    /**
     * Resolve a class by its company and catalogue.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue.
     * @param int $classid Class.
     * @return stdClass
     */
    public function class_record(int $companyid, int $catalogid, int $classid): stdClass {
        global $DB;
        $this->catalog($companyid, $catalogid);
        $record = $DB->get_record("koperedashboard_corp_class",
            ["id" => $classid, "companyid" => $companyid, "catalogid" => $catalogid]);
        if (!$record) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        return $record;
    }

    /**
     * Resolve a scoped enrolment.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue.
     * @param int $userid User.
     * @return stdClass|false
     */
    public function binding(int $companyid, int $catalogid, int $userid) {
        global $DB;
        $this->catalog($companyid, $catalogid);
        return $DB->get_record("koperedashboard_corp_enrol",
            ["companyid" => $companyid, "catalogid" => $catalogid, "userid" => $userid]);
    }

    /**
     * Require an active company membership and eligible account.
     *
     * @param int $companyid Company.
     * @param int $userid User.
     */
    public function require_member(int $companyid, int $userid): void {
        global $DB;
        (new company_access())->require_permission($companyid, "manageenrolments");
        if (!$DB->record_exists("koperedashboard_corp_member",
                ["companyid" => $companyid, "userid" => $userid, "status" => 1])
                || !$DB->record_exists("user", ["id" => $userid, "deleted" => 0, "suspended" => 0, "confirmed" => 1])
                || isguestuser($userid) || is_siteadmin($userid)) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
    }

    /**
     * List visible catalogue choices.
     *
     * @param int $companyid Company.
     * @return array
     */
    public function courses(int $companyid): array {
        global $DB;
        (new company_access())->require_permission($companyid, "manageenrolments");
        $records = $DB->get_recordset_sql("SELECT l.id AS linkid, c.id, c.fullname, c.category, c.visible
            FROM {koperedashboard_corp_course} l JOIN {course} c ON c.id = l.courseid
            WHERE l.companyid = :companyid ORDER BY c.fullname, l.id", ["companyid" => $companyid]);
        $result = [];
        try {
            foreach ($records as $course) {
                if ((new catalog_repository())->visible($course)
                        && operational_access::allowed((int)$course->id, "manageenrolments")) {
                    $result[$course->linkid] = format_string($course->fullname, true,
                        ["context" => \context_course::instance($course->id)]);
                }
            }
        } finally {
            $records->close();
        }
        return $result;
    }

    /**
     * Read scoped classes including inactive ones for reconciliation.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue.
     * @return array
     */
    public function classes(int $companyid, int $catalogid): array {
        global $DB;
        $this->catalog($companyid, $catalogid);
        return $DB->get_records("koperedashboard_corp_class",
            ["companyid" => $companyid, "catalogid" => $catalogid], "name ASC, id ASC");
    }

    /**
     * Search members and show current binding status.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue.
     * @param string $query Name search.
     * @param int $offset Offset.
     * @return array
     */
    public function members(int $companyid, int $catalogid, string $query, int $offset): array {
        global $DB;
        $this->catalog($companyid, $catalogid);
        $params = ["companyid" => $companyid, "catalogid" => $catalogid];
        $where = "m.companyid = :companyid AND u.deleted = 0 AND (m.status = 1 OR b.id IS NOT NULL)";
        if (trim($query) !== "") {
            $like = "%" . $DB->sql_like_escape(trim($query)) . "%";
            $where .= " AND (" . $DB->sql_like("u.firstname", ":first", false)
                . " OR " . $DB->sql_like("u.lastname", ":last", false) . ")";
            $params += ["first" => $like, "last" => $like];
        }
        $from = " FROM {koperedashboard_corp_member} m JOIN {user} u ON u.id = m.userid
            LEFT JOIN {koperedashboard_corp_enrol} b ON b.catalogid = :catalogid AND b.userid = u.id
                AND b.companyid = m.companyid WHERE " . $where;
        return [
            "total" => $DB->count_records_sql("SELECT COUNT(1)" . $from, $params),
            "records" => $DB->get_records_sql("SELECT u.id, u.firstname, u.lastname, b.id AS bindingid,
                b.status AS bindingstatus, b.classid, b.revision" . $from . " ORDER BY u.lastname, u.firstname, u.id",
                $params, max(0, $offset), 25),
        ];
    }
}
