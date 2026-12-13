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
 * Scoped aggregate dashboard queries.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\repository;

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\access\operational_access;

/**
 * Aggregate only records in a previously authorized company and visible catalogue.
 */
final class dashboard_repository {
    /**
     * Return native-visible catalogue links, including inactive links.
     *
     * @param int $companyid Company.
     * @return array
     */
    public function courses(int $companyid): array {
        global $DB;
        $access = new company_access();
        $access->require_access($companyid);
        $allowed = false;
        foreach (["managecatalog", "manageclasses", "managelicenses", "manageenrolments"] as $operation) {
            $allowed = $allowed || $access->can_manage($companyid, $operation);
        }
        if (!$allowed) {
            return [];
        }
        $records = $DB->get_recordset_sql("SELECT l.id AS linkid, c.id, c.fullname, c.category, c.visible,
                l.status AS linkstatus
            FROM {koperedashboard_corp_course} l JOIN {course} c ON c.id = l.courseid
            WHERE l.companyid = :companyid ORDER BY c.fullname, l.id", ["companyid" => $companyid]);
        $result = [];
        $visibility = new catalog_repository();
        try {
            foreach ($records as $course) {
                if ($visibility->visible($course)) {
                    $result[(int)$course->linkid] = $course;
                }
            }
        } finally {
            $records->close();
        }
        return $result;
    }

    /**
     * Count active eligible collaborators independently of course filtering.
     *
     * @param int $companyid Company.
     * @return int
     */
    public function members(int $companyid): int {
        global $DB;
        (new company_access())->require_permission($companyid, "manageusers");
        return $DB->count_records_sql("SELECT COUNT(1)
            FROM {koperedashboard_corp_member} m JOIN {user} u ON u.id = m.userid
            WHERE m.companyid = :companyid AND m.status = 1 AND u.deleted = 0 AND u.suspended = 0 AND u.confirmed = 1",
            ["companyid" => $companyid]);
    }

    /**
     * Group class or enrolment counts by visible catalogue link.
     *
     * @param int $companyid Company.
     * @param array $links Requested visible link IDs.
     * @param string $kind Class or enrolment.
     * @return array
     */
    public function counts(int $companyid, array $links, string $kind): array {
        global $DB;
        $operations = ["class" => "manageclasses", "enrol" => "manageenrolments"];
        if (!isset($operations[$kind])) {
            throw new \coding_exception("Unsupported dashboard aggregate");
        }
        (new company_access())->require_permission($companyid, $operations[$kind]);
        $result = [];
        foreach ($this->chunks($companyid, $links, $operations[$kind]) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, "link");
            $table = "koperedashboard_corp_" . $kind;
            $sql = "SELECT catalogid, COUNT(1) AS total FROM {{$table}}
                WHERE companyid = :companyid AND catalogid $in AND status = 1 GROUP BY catalogid";
            foreach ($DB->get_records_sql($sql, $params + ["companyid" => $companyid]) as $row) {
                $result[(int)$row->catalogid] = (int)$row->total;
            }
        }
        return $result;
    }

    /**
     * Yield licence terms and SQL-aggregated accounting by lot.
     *
     * @param int $companyid Company.
     * @param array $links Requested link IDs.
     * @return \Generator
     */
    public function lots(int $companyid, array $links): \Generator {
        global $DB;
        (new company_access())->require_permission($companyid, "managelicenses");
        foreach ($this->chunks($companyid, $links) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, "lotlink");
            $sql = "SELECT l.id, l.catalogid, l.quantity, l.unlimited, l.reusable, l.validfrom, l.validuntil,
                    l.status, COALESCE(SUM(CASE WHEN a.id IS NOT NULL AND
                        (l.reusable = 0 OR a.status <> 0) THEN a.units ELSE 0 END), 0) AS usedunits,
                    SUM(CASE WHEN a.id IS NOT NULL AND (a.units <= 0 OR a.status NOT IN (0, 1, 2))
                        THEN 1 ELSE 0 END) AS invalidunits
                FROM {koperedashboard_corp_license} l LEFT JOIN {koperedashboard_corp_alloc} a ON a.licenseid = l.id
                WHERE l.companyid = :companyid AND l.catalogid $in
                GROUP BY l.id, l.catalogid, l.quantity, l.unlimited, l.reusable, l.validfrom, l.validuntil, l.status
                ORDER BY l.id";
            $records = $DB->get_recordset_sql($sql, $params + ["companyid" => $companyid]);
            try {
                foreach ($records as $lot) {
                    yield $lot;
                }
            } finally {
                $records->close();
            }
        }
    }

    /**
     * Return latest non-personal licence movements for visible links.
     *
     * @param int $companyid Company.
     * @param array $links Requested link IDs.
     * @return array
     */
    public function movements(int $companyid, array $links): array {
        global $DB;
        (new company_access())->require_permission($companyid, "managelicenses");
        $result = [];
        foreach ($this->chunks($companyid, $links) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, "movlink");
            $sql = "SELECT h.id, h.action, h.timecreated, l.catalogid
                FROM {koperedashboard_corp_ledger} h JOIN {koperedashboard_corp_license} l ON l.id = h.licenseid
                WHERE h.companyid = :companyid AND l.companyid = :lotcompany AND l.catalogid $in
                ORDER BY h.timecreated DESC, h.id DESC";
            $result = array_merge($result, array_values($DB->get_records_sql($sql,
                $params + ["companyid" => $companyid, "lotcompany" => $companyid], 0, 10)));
        }
        usort($result, static function($a, $b) {
            return [$b->timecreated, $b->id] <=> [$a->timecreated, $a->id];
        });
        return array_slice($result, 0, 10);
    }

    /**
     * Inspect at most 50 recent bindings, without exposing user identifiers to the UI.
     *
     * @param int $companyid Company.
     * @param array $links Requested link IDs.
     * @return array
     */
    public function sample(int $companyid, array $links): array {
        global $DB;
        (new company_access())->require_permission($companyid, "manageenrolments");
        $rows = [];
        $total = 0;
        foreach ($this->chunks($companyid, $links, "manageenrolments") as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, "samplelink");
            $where = "companyid = :companyid AND catalogid $in";
            $params += ["companyid" => $companyid];
            $total += $DB->count_records_select("koperedashboard_corp_enrol", $where, $params);
            $rows = array_merge($rows, array_values($DB->get_records_select("koperedashboard_corp_enrol",
                $where, $params, "timemodified DESC, id DESC", "id,catalogid,userid,timemodified", 0, 50)));
        }
        usort($rows, static function($a, $b) {
            return [$b->timemodified, $b->id] <=> [$a->timemodified, $a->id];
        });
        return ["total" => $total, "records" => array_slice($rows, 0, 50)];
    }

    /**
     * Reauthorize requested links and bound SQL parameter counts.
     *
     * @param int $companyid Company.
     * @param array $links Requested link IDs.
     * @param string $operation Optional full-course native authorization.
     * @return array
     */
    private function chunks(int $companyid, array $links, string $operation = ""): array {
        $courses = $this->courses($companyid);
        if ($operation !== "") {
            $courses = array_filter($courses, static function($course) use ($operation) {
                return operational_access::allowed((int)$course->id, $operation);
            });
        }
        $visible = array_keys($courses);
        $allowed = array_values(array_intersect($visible, array_map("intval", $links)));
        return array_chunk($allowed, 500);
    }
}
