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
 * Private bounded report file generation.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\export;

use koperedashboard_corporate\report\registry;
use koperedashboard_corporate\service\report_service;
use moodle_exception;

/**
 * Generate a request-local dataformat file, then revalidate the full selected data.
 */
final class report_exporter {
    /** @var array Supported formats and file extensions. */
    public const FORMATS = ["csv" => "csv", "excel" => "xlsx", "pdf" => "pdf"];

    /**
     * Neutralize spreadsheet formulas including leading control and Unicode whitespace.
     *
     * @param string $value Cell value.
     * @return string
     */
    public static function spreadsheet_cell(string $value): string {
        if (preg_match("/^[\\p{Z}\\p{C}\\s]*[=+\\-@\\x{FF1D}\\x{FF0B}\\x{FF0D}\\x{FF20}]/u", $value)
                || preg_match("/^[\\t\\r\\n]/", $value)) {
            return "'" . $value;
        }
        return $value;
    }

    /**
     * Generate and validate a temporary report.
     *
     * @param string $type Report type.
     * @param array $filter Filters.
     * @param array $columns Selected columns.
     * @param string $format Format.
     * @return string Private request-local pathname.
     */
    public function generate(string $type, array $filter, array $columns, string $format): string {
        if (!isset(self::FORMATS[$format])) {
            throw new moodle_exception("invalidfield", "koperedashboard_corporate");
        }
        $service = new report_service();
        $snapshot = $service->snapshot($type, $filter, $columns, true);
        // The PDF writer lays out each cell with TCPDF; keep its workload smaller.
        if ($format === "pdf" && $snapshot["total"] > 100) {
            throw new moodle_exception("report_pdflimit", "koperedashboard_corporate");
        }
        $path = \core\dataformat::write_data("corporate-report", $format, $snapshot["columns"], $snapshot["rows"],
            static function($row, bool $supportshtml) {
                return array_map(static function($cell) use ($supportshtml) {
                    return $supportshtml ? s($cell) : self::spreadsheet_cell($cell);
                }, $row);
            });
        try {
            if (!is_file($path) || filesize($path) > 20 * 1024 * 1024) {
                throw new moodle_exception("report_limit", "koperedashboard_corporate");
            }
            (new registry())->require_source($filter["companyid"], $type, true);
            $current = $service->snapshot($type, $filter, $columns, true);
            if ($snapshot !== $current) {
                throw new moodle_exception("report_changed", "koperedashboard_corporate");
            }
            return $path;
        } catch (\Throwable $exception) {
            if (is_file($path)) {
                unlink($path);
            }
            throw $exception;
        }
    }
}
