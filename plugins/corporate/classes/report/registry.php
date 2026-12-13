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
 * Allowlisted corporate report registry.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\report;

use koperedashboard_corporate\access\company_access;
use moodle_exception;

/**
 * Select a source only after checking its specific corporate permissions.
 */
final class registry {
    /** @var array Required operations per report. */
    private const OPERATIONS = [
        "members" => ["manageusers"],
        "catalogue" => ["managecatalog"],
        "classes" => ["manageclasses"],
        "licences" => ["managelicenses"],
        "enrolments" => ["manageenrolments"],
        "progress" => ["viewprogress"],
        "grades" => ["viewprogress", "viewgrades"],
        "certificates" => ["viewcertificates"],
        "movements" => ["managelicenses"],
    ];

    /**
     * Check permission to read a source and, when requested, export it.
     *
     * @param int $companyid Company.
     * @param string $type Report identifier.
     * @param bool $export Export request.
     */
    public function require_source(int $companyid, string $type, bool $export = false): void {
        $access = new company_access();
        $access->require_access($companyid);
        if (!isset(self::OPERATIONS[$type])) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        if ($export) {
            $access->require_permission($companyid, "exportreports");
        }
        foreach (self::OPERATIONS[$type] as $operation) {
            $access->require_permission($companyid, $operation);
        }
    }

    /**
     * List only authorized report names.
     *
     * @param int $companyid Company.
     * @return array
     */
    public function options(int $companyid): array {
        $access = new company_access();
        $access->require_access($companyid);
        $result = [];
        foreach (self::OPERATIONS as $type => $operations) {
            $allowed = true;
            foreach ($operations as $operation) {
                $allowed = $allowed && $access->can_manage($companyid, $operation);
            }
            if ($allowed) {
                $result[$type] = get_string("reporttype_" . $type, "koperedashboard_corporate");
            }
        }
        return $result;
    }

    /**
     * Instantiate a fixed provider, never a user-selected class name.
     *
     * @param int $companyid Company.
     * @param string $type Report identifier.
     * @param bool $export Export request.
     * @return provider
     */
    public function get(int $companyid, string $type, bool $export = false): provider {
        $this->require_source($companyid, $type, $export);
        if (in_array($type, ["progress", "grades", "certificates"], true)) {
            return new academic_provider($type);
        }
        return new operational_provider($type);
    }
}
