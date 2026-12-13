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
 * Native permissions for full-course corporate administration.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\access;

use context_course;

/**
 * Full-course administrative views cannot safely represent partial native group access.
 * Academic reports retain their separate, group-aware scopes.
 */
final class operational_access {
    /**
     * Check whole-course administrative visibility, including native access and group restrictions.
     *
     * @param int $courseid Native course.
     * @param string $operation Corporate operation.
     * @return bool
     */
    public static function allowed(int $courseid, string $operation): bool {
        if (!in_array($operation, ["manageclasses", "manageenrolments"], true)) {
            return false;
        }
        $context = context_course::instance($courseid);
        if (!can_access_course(get_course($courseid), null, "", true)) {
            return false;
        }
        $caps = ["moodle/course:managegroups", "moodle/site:accessallgroups"];
        if ($operation === "manageenrolments") {
            $caps[] = "moodle/course:viewparticipants";
            $caps[] = "moodle/user:viewdetails";
        }
        foreach ($caps as $cap) {
            if (!has_capability($cap, $context)) {
                return false;
            }
        }
        return true;
    }
}
