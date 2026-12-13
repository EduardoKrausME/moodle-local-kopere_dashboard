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
 * Authorized original certificate archive.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\export;

use koperedashboard_corporate\report\registry;
use koperedashboard_corporate\service\certificate_service;
use koperedashboard_corporate\service\report_service;
use moodle_exception;

/**
 * Bundle existing original files only, with individual authorization at both boundaries.
 */
final class certificate_archive {
    /** Maximum original documents per archive. */
    public const MAX_FILES = 50;

    /** Maximum original content bytes. */
    public const MAX_BYTES = 104857600;

    /**
     * Generate a private temporary ZIP of the filtered available originals.
     *
     * @param array $filter Certificate selection.
     * @return string Request-local archive path.
     */
    public function generate(array $filter): string {
        global $CFG;
        require_once($CFG->libdir . "/filelib.php");
        $company = $filter["companyid"];
        $registry = new registry();
        $registry->require_source($company, "certificates", true);
        $reports = new report_service();
        $snapshot = $reports->snapshot("certificates", $filter, [], true);
        $documents = $snapshot["documents"];
        if (!$documents || count($documents) > self::MAX_FILES) {
            throw new moodle_exception("report_ziplimit", "koperedashboard_corporate");
        }
        $service = new certificate_service();
        $files = [];
        $hashes = [];
        $size = 0;
        foreach ($documents as [$catalog, $issue]) {
            $file = $service->file($company, $catalog, $issue);
            $size += $file->get_filesize();
            if ($size > self::MAX_BYTES) {
                throw new moodle_exception("report_ziplimit", "koperedashboard_corporate");
            }
            $filename = "certificate-" . $catalog . "-" . $issue . ".pdf";
            $files[$filename] = $file;
            $hashes[$filename] = $file->get_contenthash();
        }
        $path = make_request_directory() . "/corporate-certificates.zip";
        try {
            if (!get_file_packer("application/zip")->archive_to_pathname($files, $path, false)
                    || !is_file($path) || filesize($path) > self::MAX_BYTES) {
                throw new moodle_exception("report_ziplimit", "koperedashboard_corporate");
            }
            $registry->require_source($company, "certificates", true);
            if ($reports->snapshot("certificates", $filter, [], true) !== $snapshot) {
                throw new moodle_exception("report_changed", "koperedashboard_corporate");
            }
            foreach ($documents as [$catalog, $issue]) {
                $file = $service->file($company, $catalog, $issue);
                if ($file->get_contenthash() !== $hashes["certificate-" . $catalog . "-" . $issue . ".pdf"]) {
                    throw new moodle_exception("report_changed", "koperedashboard_corporate");
                }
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
