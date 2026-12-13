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
 * Licence template data preparation.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\output;

use stdClass;

/**
 * Convert commercial terms into safe, localized presentation data.
 */
final class license_presentation {
    /**
     * Format the commercial terms of a lot or ledger snapshot.
     *
     * @param stdClass $terms Terms record.
     * @return array
     */
    public static function terms(stdClass $terms): array {
        $component = "koperedashboard_corporate";
        return [
            "quantity" => $terms->unlimited ? get_string("licenseunlimited", $component) : (string)$terms->quantity,
            "reusable" => get_string($terms->reusable ? "yes" : "no"),
            "start" => $terms->validfrom ? userdate($terms->validfrom) : get_string("licensenolimit", $component),
            "end" => $terms->validuntil ? userdate($terms->validuntil) : get_string("licensenolimit", $component),
            "status" => get_string($terms->status ? "active" : "inactive", $component),
        ];
    }
}
