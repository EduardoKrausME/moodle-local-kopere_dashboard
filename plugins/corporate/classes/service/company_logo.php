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
 * Company logo storage and access.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use context_system;
use koperedashboard_corporate\access\company_access;
use moodle_exception;
use moodle_url;

/**
 * Store and serve private company raster images.
 */
final class company_logo {
    /**
     * Options shared by draft preparation and file saving.
     *
     * @return array
     */
    public static function options(): array {
        return [
            "subdirs" => 0, "maxfiles" => 1, "maxbytes" => 2097152,
            "accepted_types" => [".jpg", ".jpeg", ".png", ".webp"],
        ];
    }

    /**
     * Save the draft image and validate its actual MIME and dimensions.
     *
     * @param int $id Company identifier.
     * @param int $draftid Draft item identifier.
     */
    public static function save(int $id, int $draftid): void {
        (new company_access())->require_permission($id, "managecompanies");
        if ($draftid <= 0) {
            throw new moodle_exception("invalidlogo", "koperedashboard_corporate");
        }
        $context = context_system::instance();
        file_save_draft_area_files($draftid, $context->id, "koperedashboard_corporate", "logo", $id, self::options());
        $files = get_file_storage()->get_area_files($context->id, "koperedashboard_corporate", "logo", $id, "id", false);
        if (count($files) > 1) {
            throw new moodle_exception("invalidlogo", "koperedashboard_corporate");
        }
        foreach ($files as $file) {
            $info = $file->get_imageinfo();
            if ($file->is_external_file() || !$info || $file->get_mimetype() !== $info["mimetype"]
                    || !in_array($info["mimetype"], ["image/jpeg", "image/png", "image/webp"], true)
                    || $file->get_filesize() > 2097152 || $info["width"] > 4096 || $info["height"] > 4096
                    || $info["width"] < 1 || $info["height"] < 1
                    || $file->get_filepath() !== "/") {
                throw new moodle_exception("invalidlogo", "koperedashboard_corporate");
            }
        }
    }

    /**
     * Get a protected logo URL for an authorized company.
     *
     * @param int $id Company identifier.
     * @return string
     */
    public static function url(int $id): string {
        (new company_access())->require_access($id);
        $context = context_system::instance();
        $files = get_file_storage()->get_area_files($context->id, "koperedashboard_corporate", "logo", $id, "id", false);
        foreach ($files as $file) {
            return moodle_url::make_pluginfile_url($context->id, "koperedashboard_corporate", "logo",
                $id, $file->get_filepath(), $file->get_filename())->out(true);
        }
        return "";
    }

    /**
     * Serve only an authorized company logo, with no shared cache.
     *
     * @param \context $context Requested context.
     * @param string $filearea File area.
     * @param array $args Item identifier and file name.
     * @param bool $forcedownload Download flag.
     * @param array $options Sending options.
     * @return bool
     */
    public static function serve(\context $context, string $filearea, array $args, bool $forcedownload, array $options): bool {
        if ($context->contextlevel !== CONTEXT_SYSTEM || $filearea !== "logo" || count($args) !== 2
                || !ctype_digit((string)$args[0])) {
            return false;
        }
        require_login();
        $id = (int)$args[0];
        if (!(new company_access())->can_access($id)) {
            return false;
        }
        $file = get_file_storage()->get_file($context->id, "koperedashboard_corporate", "logo", $id, "/", $args[1]);
        if (!$file || $file->is_directory() || !in_array($file->get_mimetype(), ["image/jpeg", "image/png", "image/webp"], true)) {
            return false;
        }
        $options["cacheability"] = "private";
        send_stored_file($file, 0, 0, $forcedownload, $options);
        return true;
    }
}
