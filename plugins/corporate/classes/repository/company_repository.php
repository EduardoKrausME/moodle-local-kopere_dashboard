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
 * Corporate company persistence.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\repository;

use stdClass;

/**
 * Company persistence and scoped search.
 */
final class company_repository {
    /**
     * Active company status.
     */
    public const ACTIVE = 1;

    /**

     * Inactive company status.

     */
    public const INACTIVE = 0;

    /**
     * Check whether the company exists, optionally requiring active status.
     *
     * @param int $companyid Company identifier.
     * @param bool $activeonly Limit to active companies.
     * @return bool
     */
    public function exists(int $companyid, bool $activeonly = true): bool {
        global $DB;
        $conditions = ["id" => $companyid];
        if ($activeonly) {
            $conditions["status"] = self::ACTIVE;
        }
        return $DB->record_exists("koperedashboard_corp_company", $conditions);
    }

    /**
     * Get identifiers for trusted global administration only.
     *
     * @return int[]
     */
    public function all_ids(): array {
        global $DB;
        return array_map("intval", $DB->get_fieldset_select("koperedashboard_corp_company", "id", "1 = 1"));
    }

    /**
     * Retrieve a company only after checking the current actor's scope.
     *
     * @param int $companyid Company identifier.
     * @return stdClass
     */
    public function get(int $companyid): stdClass {
        global $DB;
        $access = new \koperedashboard_corporate\access\company_access();
        $access->require_access($companyid);
        $conditions = ["id" => $companyid];
        if (!$access->is_global_manager()) {
            $conditions["status"] = self::ACTIVE;
        }
        return $DB->get_record("koperedashboard_corp_company", $conditions, "*", MUST_EXIST);
    }

    /**
     * Search company records directly within the current actor's scope.
     *
     * @param string $query Search term.
     * @param int $status Status or -1 for all.
     * @param int $offset Pagination offset.
     * @param int $limit Page size.
     * @return array
     */
    public function search(string $query, int $status, int $offset, int $limit): array {
        global $DB, $USER;
        $access = new \koperedashboard_corporate\access\company_access();
        if (!$access->can_view()) {
            throw new \moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $where = ["1 = 1"];
        $params = [];
        if (!$access->is_global_manager()) {
            $where[] = "c.status = 1 AND EXISTS (
                SELECT 1 FROM {koperedashboard_corp_grant} g
                 WHERE g.companyid = c.id AND g.userid = :actor AND g.status = 1 AND g.permission = :grantpermission)";
            $params["actor"] = $USER->id;
            $params["grantpermission"] = "view";
        }
        if ($status === 0 || $status === 1) {
            $where[] = "c.status = :status";
            $params["status"] = $status;
        }
        if ($query !== "") {
            $like = "%" . $DB->sql_like_escape($query) . "%";
            $where[] = "(" . $DB->sql_like("c.name", ":name", false) . " OR "
                . $DB->sql_like("c.idnumber", ":idnumber", false) . ")";
            $params["name"] = $like;
            $params["idnumber"] = $like;
        }
        $from = " FROM {koperedashboard_corp_company} c WHERE " . implode(" AND ", $where);
        return [
            "total" => $DB->count_records_sql("SELECT COUNT(1)" . $from, $params),
            "records" => $DB->get_records_sql("SELECT c.id, c.name, c.idnumber, c.status, c.country" . $from
                . " ORDER BY c.name, c.id", $params, max(0, $offset), min(100, max(1, $limit))),
        ];
    }
}
