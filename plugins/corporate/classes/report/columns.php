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
 * Report column presentation.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\report;

/**
 * Translate column labels and normalize exported cells.
 */
final class columns {
    /**
     * Translate fixed column identifiers.
     *
     * @param array $keys Column keys.
     * @return array
     */
    public static function labels(array $keys): array {
        $result = [];
        foreach ($keys as $key) {
            $result[$key] = get_string("reportcol_" . $key, "koperedashboard_corporate");
        }
        return $result;
    }

    /**
     * Translate booleans.
     *
     * @param bool $value Value.
     * @return string
     */
    public static function yesno(bool $value): string {
        return get_string($value ? "yes" : "no");
    }

    /**
     * Normalize a scalar without disclosing hidden fields or treating zero as absent.
     *
     * @param mixed $value Value.
     * @return string
     */
    public static function cell($value): string {
        if ($value === null) {
            return get_string("progress_unavailable", "koperedashboard_corporate");
        }
        $text = html_entity_decode(strip_tags((string)$value), ENT_QUOTES, "UTF-8");
        if (\core_text::strlen($text) > 1024) {
            throw new \moodle_exception("report_limit", "koperedashboard_corporate");
        }
        return $text;
    }
}
