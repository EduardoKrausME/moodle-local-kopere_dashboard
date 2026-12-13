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
 * Uncached delivery of private request-local report files.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\export;

/**
 * Stream only a generated local file and remove it, including on aborted requests.
 */
final class private_download {
    /**
     * Stream the report without shared caching or a permanent URL.
     *
     * @param string $path Generated pathname.
     * @param string $filename Fixed download filename.
     */
    public static function send(string $path, string $filename): void {
        global $CFG;
        require_once($CFG->libdir . "/filelib.php");
        $path = self::validate($path, $filename);
        \core_shutdown_manager::register_function("send_temp_file_finished", [$path]);
        \core\session\manager::write_close();
        header("Content-Type: " . get_mimetype_for_sending($filename));
        header("Content-Disposition: attachment; filename=\"" . $filename . "\"");
        header("Cache-Control: private, no-store, max-age=0");
        header("Pragma: no-cache");
        header("Expires: 0");
        header("X-Content-Type-Options: nosniff");
        try {
            readfile($path);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * Validate the generated file before delivery.
     *
     * @param string $path Generated path.
     * @param string $filename Download filename.
     * @return string Canonical file path.
     */
    public static function validate(string $path, string $filename): string {
        $directory = realpath(get_request_storage_directory());
        $actual = realpath($path);
        if (!$directory || !$actual || dirname(dirname($actual)) !== $directory
                || is_link($path) || is_link(dirname($path)) || !is_file($actual)
                || !in_array($filename, ["corporate-report.csv", "corporate-report.xlsx", "corporate-report.pdf",
                    "corporate-certificates.zip"], true) || basename($actual) !== $filename) {
            throw new \moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        return $actual;
    }
}
