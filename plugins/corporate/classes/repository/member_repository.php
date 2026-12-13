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
 * Corporate membership persistence.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\repository;

use koperedashboard_corporate\access\company_access;

/**
 * Scoped membership lookup; no mutation is exposed in stage one.
 */
final class member_repository {
    /**
     * Check an active membership in an authorized company.
     *
     * @param int $companyid Company identifier.
     * @param int $userid Member identifier.
     * @return bool
     */
    public function is_active(int $companyid, int $userid): bool {
        global $DB;
        (new company_access())->require_access($companyid);
        return $DB->record_exists_sql(
            "SELECT m.id
               FROM {koperedashboard_corp_member} m
               JOIN {user} u ON u.id = m.userid
              WHERE m.companyid = :companyid AND m.userid = :userid
                AND m.status = :status AND u.deleted = 0 AND u.suspended = 0 AND u.confirmed = 1",
            ["companyid" => $companyid, "userid" => $userid, "status" => 1]
        );
    }

    /**
     * Search scoped membership records with stable pagination.
     *
     * @param int $companyid Company identifier.
     * @param string $query Search query.
     * @param int $status Status filter.
     * @param int $offset Pagination offset.
     * @return array
     */
    public function search(int $companyid, string $query, int $status, int $offset): array {
        global $DB;
        (new company_access())->require_permission($companyid, "manageusers");
        $params = ["companyid" => $companyid];
        $where = "m.companyid = :companyid AND u.deleted = 0";
        if ($status === 0 || $status === 1) {
            $where .= " AND m.status = :status";
            $params["status"] = $status;
        }
        if ($query !== "") {
            $like = "%" . $DB->sql_like_escape($query) . "%";
            $where .= " AND (" . $DB->sql_like("u.firstname", ":first", false) . " OR "
                . $DB->sql_like("u.lastname", ":last", false) . ")";
            $params["first"] = $like;
            $params["last"] = $like;
        }
        $from = " FROM {koperedashboard_corp_member} m JOIN {user} u ON u.id = m.userid WHERE " . $where;
        return [
            "total" => $DB->count_records_sql("SELECT COUNT(1)" . $from, $params),
            "records" => $DB->get_records_sql("SELECT m.id, m.userid, m.status, u.firstname, u.lastname, u.suspended"
                . $from . " ORDER BY u.lastname, u.firstname, m.id", $params, max(0, $offset), 25),
        ];
    }

    /**
     * Search existing accounts only for global corporate administrators.
     *
     * @param int $companyid Company identifier.
     * @param string $query Name query.
     * @return array
     */
    public function candidates(int $companyid, string $query): array {
        global $DB;
        $access = new company_access();
        $access->require_permission($companyid, "manageusers");
        if (!$access->is_global_manager() || \core_text::strlen(trim($query)) < 3) {
            return [];
        }
        $like = "%" . $DB->sql_like_escape(trim($query)) . "%";
        $sql = "SELECT id, firstname, lastname FROM {user} WHERE deleted = 0 AND suspended = 0 AND confirmed = 1 AND ("
            . $DB->sql_like("firstname", ":first", false) . " OR " . $DB->sql_like("lastname", ":last", false) . ")";
        $records = $DB->get_records_sql($sql . " ORDER BY lastname, firstname, id", ["first" => $like, "last" => $like], 0, 30);
        return array_filter($records, static function($user) {
            return !isguestuser($user->id) && !is_siteadmin($user->id);
        });
    }
}
