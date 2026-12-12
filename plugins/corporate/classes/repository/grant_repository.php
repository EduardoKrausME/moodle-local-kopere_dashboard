<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Corporate grant persistence.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\repository;

/** Internal authorization queries, never an external endpoint. */
final class grant_repository {
    /**
     * Find an active grant for an active company.
     *
     * @param int $userid Actor identifier.
     * @param int $companyid Company identifier.
     * @param string $permission Permission key.
     * @return bool
     * @internal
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
     * @internal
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
}
