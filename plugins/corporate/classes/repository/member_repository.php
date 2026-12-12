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
 * Corporate membership persistence.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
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
                AND m.status = :status AND u.deleted = 0 AND u.suspended = 0",
            ["companyid" => $companyid, "userid" => $userid, "status" => 1]
        );
    }
}
