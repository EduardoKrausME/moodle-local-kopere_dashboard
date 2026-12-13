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
 * Read report filter parameters consistently.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\report;

/**
 * Keep exact filter timestamps stable across preview and export.
 */
final class request {
    /**
     * Read validated scalar request parameters.
     *
     * @return array
     */
    public static function filters(): array {
        return ["companyid" => required_param("id", PARAM_INT), "catalogid" => optional_param("catalogid", 0, PARAM_INT),
            "classid" => optional_param("classid", 0, PARAM_INT), "query" => optional_param("q", "", PARAM_TEXT),
            "status" => optional_param("status", -1, PARAM_INT), "from" => optional_param("from", 0, PARAM_INT),
            "until" => optional_param("until", 0, PARAM_INT)];
    }

    /**
     * Convert filter to Moodle URL parameters.
     *
     * @param array $filter Filter.
     * @return array
     */
    public static function params(array $filter): array {
        return ["id" => $filter["companyid"], "catalogid" => $filter["catalogid"], "classid" => $filter["classid"],
            "q" => $filter["query"], "status" => $filter["status"], "from" => $filter["from"], "until" => $filter["until"]];
    }
}
