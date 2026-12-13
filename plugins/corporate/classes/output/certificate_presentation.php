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
 * Certificate navigation without verification codes.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\output;

use moodle_url;

/**
 * Prepare corporate-only URLs for existing documents.
 */
final class certificate_presentation {
    /**
     * Add scoped detail and file links.
     *
     * @param int $companyid Company.
     * @param array $row Certificate display row.
     * @return array
     */
    public function row(int $companyid, array $row): array {
        $params = ["id" => $companyid, "catalogid" => $row["catalogid"], "issueid" => $row["issueid"]];
        $path = "/local/kopere_dashboard/plugins/corporate/certificate.php";
        $row["url"] = new moodle_url($path, $params);
        $row["viewurl"] = new moodle_url($path, $params + ["action" => "view"]);
        $row["downloadurl"] = new moodle_url($path, $params + ["action" => "download"]);
        return $row;
    }
}
