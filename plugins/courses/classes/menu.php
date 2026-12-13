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
 * menu.php.
 *
 * @package    koperedashboard_courses
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_courses;

use coding_exception;
use context;
use core\exception\moodle_exception;
use dml_exception;
use local_kopere_dashboard\api\subplugin_manager;
use moodle_url;

/**
 * Class menu
 */
class menu {
    /**
     * Function get_definition
     *
     * @param context $context
     * @return array
     * @throws coding_exception
     * @throws moodle_exception
     * @throws dml_exception
     */
    public static function get_definition(context $context): array {
        global $PAGE;

        $path = "/local/kopere_dashboard/plugins/courses/view.php";
        $children = [];
        if ($PAGE->url->get_path() == $path) {
            $id = optional_param("id", null, PARAM_INT);
            if ($id) {
                $course = get_course($id);
                if ($course) {
                    $children = [
                        [
                            "title" => $course->fullname,
                            "url" => new moodle_url($path, ["id" => $id]),
                            "icon" => "school",
                        ],
                    ];
                }
            }
        }

        return [
            "category" => subplugin_manager::CAT_ACADEMIC,
            "items" => [
                [
                    "title" => get_string("menu_title", "koperedashboard_courses"),
                    "description" => get_string("menu_desc", "koperedashboard_courses"),
                    "url" => "/local/kopere_dashboard/plugins/courses/",
                    "icon" => "school",
                    "capability" => "koperedashboard/courses:manage",
                    "children" => $children,
                ],
            ],
        ];
    }
}
