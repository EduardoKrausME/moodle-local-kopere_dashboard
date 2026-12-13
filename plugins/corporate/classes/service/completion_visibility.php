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
 * Prevent hidden grades from being inferred through completion.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use cm_info;

/**
 * A grade-dependent completion flag is sensitive when its underlying grade is hidden.
 */
final class completion_visibility {
    /**
     * Return whether grade-dependent completion may be included.
     *
     * @param cm_info $cm Visible activity.
     * @param int $userid Participant.
     * @return bool
     */
    public static function allowed(cm_info $cm, int $userid): bool {
        global $CFG;
        if ($cm->completiongradeitemnumber === null) {
            return true;
        }
        require_once($CFG->libdir . "/gradelib.php");
        $item = \grade_item::fetch(["courseid" => $cm->course, "itemtype" => "mod",
            "itemmodule" => $cm->modname, "iteminstance" => $cm->instance,
            "itemnumber" => $cm->completiongradeitemnumber]);
        if (!$item || $item->is_hidden() || $item->needsupdate || !empty($item->calculation)) {
            return false;
        }
        $grade = \grade_grade::fetch(["itemid" => $item->id, "userid" => $userid]);
        return !$grade || !$grade->is_hidden();
    }
}
