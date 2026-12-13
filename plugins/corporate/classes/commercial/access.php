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
 * Corporate commercial authorization.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\commercial;

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\repository\catalog_repository;
use moodle_exception;
use stdClass;

/**
 * Keep pricing, requests and financial history separately authorized.
 */
final class access {
    /**
     * Check the operation and underlying source permissions.
     *
     * @param int $companyid Company.
     * @param string $operation Operation.
     * @return bool
     */
    public function allowed(int $companyid, string $operation): bool {
        $access = new company_access();
        return in_array($operation, ["manageoffers", "purchaselicenses", "vieworders"], true)
            && $access->can_manage($companyid, $operation)
            && $access->can_manage($companyid, "managecatalog")
            && $access->can_manage($companyid, "managelicenses")
            && ($operation !== "manageoffers" || $access->is_global_manager());
    }

    /**
     * Check whether the commercial page is available.
     *
     * @param int $companyid Company.
     * @return bool
     */
    public function can_open(int $companyid): bool {
        return $this->allowed($companyid, "manageoffers") || $this->allowed($companyid, "purchaselicenses")
            || $this->allowed($companyid, "vieworders");
    }

    /**
     * Require one commercial operation.
     *
     * @param int $companyid Company.
     * @param string $operation Operation.
     */
    public function require_operation(int $companyid, string $operation): void {
        if (!$this->allowed($companyid, $operation)) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
    }

    /**
     * Resolve an exact native-visible linked course, with optional active requirement.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue.
     * @param bool $active Require active company and link.
     * @return stdClass
     */
    public function course(int $companyid, int $catalogid, bool $active = false): stdClass {
        global $DB;
        if (!$this->can_open($companyid)) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $course = $DB->get_record_sql("SELECT c.id, c.fullname, c.category, c.visible, l.status AS linkstatus,
                   b.status AS companystatus
            FROM {koperedashboard_corp_course} l JOIN {course} c ON c.id = l.courseid
            JOIN {koperedashboard_corp_company} b ON b.id = l.companyid
            WHERE l.id = :catalogid AND l.companyid = :companyid",
            ["catalogid" => $catalogid, "companyid" => $companyid]);
        if (!$course || !(new catalog_repository())->visible($course)
                || ($active && (!$course->linkstatus || !$course->companystatus))) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        return $course;
    }
}
