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
 * Course util class.
 *
 * @package    local_kopere_dashboard
 * @copyright  2024 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_kopere_dashboard\util;

use core_course_list_element;
use Exception;
use moodle_url;

/**
 * Class course
 *
 * @package local_kopere_dashboard
 */
class course {
    /**
     * Function course_image
     *
     * @param $courseid
     *
     * @return bool|string
     * @throws Exception
     */
    public static function overview_image($courseid) {
        global $CFG, $OUTPUT;

        $courseimage = false;
        if ($courseid[0] != "c") {
            $course = new core_course_list_element(get_course($courseid));

            /** @var \stored_file $file */
            foreach ($course->get_course_overviewfiles() as $file) {
                $isimage = $file->is_valid_image();
                if ($isimage) {
                    $courseimage =
                         moodle_url::make_pluginfile_url(
                            $file->get_contextid(),
                            $file->get_component(),
                            $file->get_filearea(),
                            null,
                            $file->get_filepath(),
                            $file->get_filename()
                        )->out();
                }
            }
        }

        if (empty($courseimage)) {
            $courseimage = $OUTPUT->image_url("course-default", "local_kopere_dashboard")->out();
        }

        return $courseimage;
    }
}
