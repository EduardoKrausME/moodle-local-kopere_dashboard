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
 * Academic progress template data.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\output;

use moodle_url;

/**
 * Format nullable academic values and authorized navigation.
 */
final class progress_presentation {
    /**
     * Prepare a participant row.
     *
     * @param array $row Service row.
     * @param int $companyid Company.
     * @param int $catalogid Catalogue.
     * @return array
     */
    public function row(array $row, int $companyid, int $catalogid): array {
        $component = "koperedashboard_corporate";
        $row["hasprogress"] = $row["progress"] !== null;
        $row["completionlabel"] = get_string($row["coursecomplete"] === null ? "progress_unavailable"
            : ($row["coursecomplete"] ? "progress_completed" : "progress_notcompleted"), $component);
        $row["accesslabel"] = !$row["accessknown"] ? get_string("progress_unavailable", $component)
            : ($row["lastaccess"] ? userdate($row["lastaccess"]) : get_string("progress_noaccess", $component));
        $row["url"] = new moodle_url("/local/kopere_dashboard/plugins/corporate/progress_user.php",
            ["id" => $companyid, "catalogid" => $catalogid, "userid" => $row["userid"]]);
        return $row;
    }
}
