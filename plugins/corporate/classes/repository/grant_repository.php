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
 * Corporate grant persistence.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\repository;

/**
 * Internal authorization queries, never an external endpoint.
 */
final class grant_repository {
    /**
     * Find an active grant for an active company.
     *
     * @param int $userid Actor identifier.
     * @param int $companyid Company identifier.
     * @param string $permission Permission key.
     * @return bool
     */
    public function has_grant(int $userid, int $companyid, string $permission): bool {
        global $DB;
        return $DB->record_exists_sql(
            "SELECT g.id
               FROM {koperedashboard_corp_grant} g
               JOIN {koperedashboard_corp_company} c ON c.id = g.companyid
              WHERE g.userid = :userid AND g.companyid = :companyid
                AND g.permission = :permission AND g.status = :grantstatus AND c.status = :companystatus",
            [
                "userid" => $userid,
                "companyid" => $companyid,
                "permission" => $permission,
                "grantstatus" => 1,
                "companystatus" => company_repository::ACTIVE,
            ]
        );
    }

    /**
     * List active company identifiers for an active grant.
     *
     * @param int $userid Actor identifier.
     * @param string $permission Permission key.
     * @return int[]
     */
    public function company_ids(int $userid, string $permission): array {
        global $DB;
        return array_map("intval", $DB->get_fieldset_sql(
            "SELECT c.id
               FROM {koperedashboard_corp_company} c
               JOIN {koperedashboard_corp_grant} g ON g.companyid = c.id
              WHERE g.userid = :userid AND g.permission = :permission
                AND g.status = :grantstatus AND c.status = :companystatus
           ORDER BY c.id",
            ["userid" => $userid, "permission" => $permission,
                "grantstatus" => 1, "companystatus" => company_repository::ACTIVE]
        ));
    }

    /**
     * Return active permissions within the authorized company.
     *
     * @param int $companyid Company identifier.
     * @param int $userid Target identifier.
     * @return array
     */
    public function active_permissions(int $companyid, int $userid): array {
        global $DB;
        (new \koperedashboard_corporate\access\company_access())->require_permission($companyid, "managemanagers");
        return $DB->get_fieldset_select("koperedashboard_corp_grant", "permission",
            "companyid = :companyid AND userid = :userid AND status = 1",
            ["companyid" => $companyid, "userid" => $userid]);
    }

    /**
     * Check membership or prior authorization in the same company.
     *
     * @param int $companyid Company identifier.
     * @param int $userid Target identifier.
     * @return bool
     */
    public function is_candidate(int $companyid, int $userid): bool {
        global $DB;
        (new \koperedashboard_corporate\access\company_access())->require_permission($companyid, "managemanagers");
        $params = ["companyid" => $companyid, "userid" => $userid];
        return $DB->record_exists("koperedashboard_corp_member", $params + ["status" => 1])
            || $DB->record_exists("koperedashboard_corp_grant", $params);
    }

    /**
     * List managers with pagination, including revoked grants.
     *
     * @param int $companyid Company identifier.
     * @param int $offset Offset.
     * @param int $limit Page size.
     * @return array
     */
    public function managers(int $companyid, int $offset, int $limit): array {
        global $DB;
        (new \koperedashboard_corporate\access\company_access())->require_permission($companyid, "managemanagers");
        $from = " FROM {user} u WHERE u.deleted = 0 AND EXISTS (
            SELECT 1 FROM {koperedashboard_corp_grant} g WHERE g.userid = u.id AND g.companyid = :companyid)";
        $params = ["companyid" => $companyid];
        return [
            "total" => $DB->count_records_sql("SELECT COUNT(1)" . $from, $params),
            "records" => $DB->get_records_sql("SELECT u.id, u.firstname, u.lastname, u.suspended" . $from
                . " ORDER BY u.lastname, u.firstname, u.id", $params, max(0, $offset), min(100, max(1, $limit))),
        ];
    }

    /**
     * Search eligible users by name; delegated searches are company-scoped.
     *
     * @param int $companyid Company identifier.
     * @param string $query Name query.
     * @return array
     */
    public function candidates(int $companyid, string $query): array {
        global $DB, $USER;
        $access = new \koperedashboard_corporate\access\company_access();
        $access->require_permission($companyid, "managemanagers");
        if (\core_text::strlen(trim($query)) < 3) {
            return [];
        }
        $like = "%" . $DB->sql_like_escape(trim($query)) . "%";
        $params = ["actor" => $USER->id, "first" => $like, "last" => $like];
        $where = "u.deleted = 0 AND u.suspended = 0 AND u.confirmed = 1 AND u.id <> :actor AND ("
            . $DB->sql_like("u.firstname", ":first", false) . " OR " . $DB->sql_like("u.lastname", ":last", false) . ")";
        if (!$access->is_global_manager()) {
            $where .= " AND (EXISTS (SELECT 1 FROM {koperedashboard_corp_member} m
                WHERE m.companyid = :membercompany AND m.userid = u.id AND m.status = 1)
                OR EXISTS (SELECT 1 FROM {koperedashboard_corp_grant} g
                WHERE g.companyid = :grantcompany AND g.userid = u.id))";
            $params["membercompany"] = $companyid;
            $params["grantcompany"] = $companyid;
        }
        $records = $DB->get_records_sql("SELECT u.id, u.firstname, u.lastname FROM {user} u WHERE " . $where
            . " ORDER BY u.lastname, u.firstname, u.id", $params, 0, 30);
        $service = new \koperedashboard_corporate\service\manager_service();
        return array_filter($records, static function($user) use ($service, $companyid) {
            return $service->can_edit_target($companyid, (int)$user->id)
                && has_capability(\koperedashboard_corporate\access\company_access::VIEW, \context_system::instance(), $user->id);
        });
    }
}
