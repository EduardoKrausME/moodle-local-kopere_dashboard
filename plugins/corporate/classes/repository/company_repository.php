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
 * Corporate company persistence.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\repository;

use stdClass;

/** Read-only company persistence for the foundation. */
final class company_repository {
    /** Active company status. */
    public const ACTIVE = 1;

    /** Inactive company status. */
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
     * @internal Use company_access rather than calling from a controller.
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
}
