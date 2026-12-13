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
 * Native activity and group visibility for academic reports.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use cm_info;
use context_module;

/**
 * Restrict activity data to modules visible to both manager and participant.
 */
final class academic_visibility {
    /**
     * Check module visibility and native separate-group access.
     *
     * @param cm_info $actorcm Manager module info.
     * @param cm_info $studentcm Participant module info.
     * @param int $userid Participant.
     * @return bool
     */
    public function activity(cm_info $actorcm, cm_info $studentcm, int $userid): bool {
        global $CFG;
        require_once($CFG->dirroot . "/group/lib.php");
        if ($actorcm->id !== $studentcm->id || $actorcm->course !== $studentcm->course
                || $actorcm->deletioninprogress || $studentcm->deletioninprogress
                || !$actorcm->uservisible || !$studentcm->uservisible || !$actorcm->visible || !$studentcm->visible) {
            return false;
        }
        if (groups_get_activity_groupmode($actorcm) !== SEPARATEGROUPS
                || has_capability("moodle/site:accessallgroups", context_module::instance($actorcm->id))) {
            return true;
        }
        $allowed = groups_get_activity_allowed_groups($actorcm);
        $membergroups = groups_get_all_groups($actorcm->course, $userid, $actorcm->groupingid);
        return (bool)array_intersect_key($allowed, $membergroups);
    }
}
