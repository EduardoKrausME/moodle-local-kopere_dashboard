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
 * Editor.
 *
 * @package    local_kopere_dashboard
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once("../../../config.php");
require_once("../lib.php");

require_login();
$context = context_system::instance();
require_capability("moodle/site:config", $context);

$page = required_param("page", PARAM_TEXT);

$component = "local_kopere_dashboard";
$contextid = $context->id;
$adminid = get_admin()->id;
$filearea = "editor_{$page}";

if (isset($_FILES["file"]["name"])) {

    $aloweb = [
        "png", "jpg", "jpeg", "gif", "svg", "webp",
        "webm", "mp4",
        "mp3",
        "pdf",
    ];

    $extension = pathinfo($_FILES["file"]["name"], PATHINFO_EXTENSION);
    if (in_array($extension, $aloweb)) {
        $fs = get_file_storage();
        $filerecord = (object) [
            "component" => $component,
            "contextid" => $contextid,
            "userid" => $adminid,
            "filearea" => $filearea,
            "filepath" => "/",
            "itemid" => time() - 1714787612,
            "filename" => $_FILES["file"]["name"],
        ];
        $fs->create_file_from_pathname($filerecord, $_FILES["file"]["tmp_name"]);

        $url = moodle_url::make_file_url(
            "{$CFG->wwwroot}/pluginfile.php",
            "/{$contextid}/local_kopere_dashboard/{$filerecord->filearea}/" .
            "{$filerecord->itemid}{$filerecord->filepath}{$filerecord->filename}"
        );

        echo json_encode([
            "name" => $_FILES["file"]["name"],
            "type" => "file",
            "path" => $url->out(false),
            "size" => filesize($_FILES["file"]["tmp_name"]),
        ]);

        die();
    } else {
        die("File type {$extension} not allowed!");
    }
}

$fs = get_file_storage();
$files = $fs->get_area_files($contextid, $component, $filearea, false, $sort = "filename", false);

$items = [];
/** @var stored_file $file */
foreach ($files as $file) {
    $url = moodle_url::make_file_url(
        "{$CFG->wwwroot}/pluginfile.php",
        "/{$contextid}/local_kopere_dashboard/{$file->get_filearea()}/" .
        "{$file->get_itemid()}{$file->get_filepath()}{$file->get_filename()}"
    );
    $items[] = [
        "name" => $file->get_filename(),
        "type" => "file",
        "path" => $url->out(false),
        "size" => $file->get_filesize(),
        "info" => "Upload file",
    ];
}

$sql = "SELECT * FROM {course}";
$courses = $DB->get_records_sql($sql);

foreach ($courses as $course) {
    $courseobj = new core_course_list_element($course);
    foreach ($courseobj->get_course_overviewfiles() as $file) {
        $isimage = $file->is_valid_image();
        if ($isimage) {
            $courseimage = moodle_url::make_pluginfile_url(
                $file->get_contextid(),
                $file->get_component(),
                $file->get_filearea(),
                null,
                $file->get_filepath(),
                $file->get_filename()
            )->out();

            $items[] = [
                "name" => $file->get_filename(),
                "type" => "file",
                "path" => $courseimage,
                "size" => $file->get_filesize(),
                "info" => "Course file",
            ];
        }
    }
}

header("Content-Type: application/json");
echo json_encode([
    "name" => "",
    "type" => "folder",
    "path" => "",
    "items" => $items,
]);
die();
