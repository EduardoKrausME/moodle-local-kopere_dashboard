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
 * Ownership and consistency checks for native groups.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use context_course;
use moodle_exception;
use stdClass;

/**
 * Create and rename only groups owned by the class record.
 */
final class class_group {
    /**
     * Derive the expected human-readable group name.
     *
     * @param stdClass $record Class metadata.
     * @return string
     */
    public function name(stdClass $record): string {
        return "[C" . $record->companyid . "/" . $record->idnumber . "] " . $record->name;
    }

    /**
     * Determine whether a group still belongs to the class and has its expected name.
     *
     * @param stdClass $record Class record.
     * @param int $courseid Native course.
     * @return string
     */
    public function consistency(stdClass $record, int $courseid): string {
        global $DB;
        $group = $DB->get_record("groups", ["id" => $record->groupid], "id,courseid,idnumber,name");
        if (!$group) {
            return "missing";
        }
        if ((int)$group->courseid !== $courseid || $group->idnumber !== $record->groupmarker
                || $DB->count_records("groups", ["courseid" => $courseid, "idnumber" => $record->groupmarker]) !== 1) {
            return "conflict";
        }
        return $group->name === $this->name($record) ? "ok" : "drift";
    }

    /**
     * Create a new dedicated group, without adopting an existing group.
     *
     * @param stdClass $record Class metadata including random marker.
     * @param int $courseid Native course.
     * @return int
     */
    public function create(stdClass $record, int $courseid): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . "/group/lib.php");
        require_capability("moodle/course:managegroups", context_course::instance($courseid));
        $name = $this->name($record);
        if ($DB->record_exists("groups", ["courseid" => $courseid, "name" => $name])
                || $DB->record_exists("groups", ["courseid" => $courseid, "idnumber" => $record->groupmarker])) {
            throw new moodle_exception("classgroupconflict", "koperedashboard_corporate");
        }
        return (int)groups_create_group((object)[
            "courseid" => $courseid, "name" => $name, "idnumber" => $record->groupmarker,
            "description" => "", "descriptionformat" => FORMAT_PLAIN,
            "visibility" => GROUPS_VISIBILITY_MEMBERS, "participation" => 1, "enablemessaging" => 0,
        ]);
    }

    /**
     * Rename only an intact group; preserve all unrelated group settings.
     *
     * @param stdClass $before Previous class record.
     * @param stdClass $after New class record.
     * @param int $courseid Native course.
     */
    public function rename(stdClass $before, stdClass $after, int $courseid): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . "/group/lib.php");
        $context = context_course::instance($courseid);
        require_capability("moodle/course:managegroups", $context);
        if ($this->consistency($before, $courseid) !== "ok") {
            throw new moodle_exception("classgroupconflict", "koperedashboard_corporate");
        }
        $name = $this->name($after);
        if ($name === $this->name($before)) {
            return;
        }
        if ($DB->record_exists_select("groups", "courseid = :courseid AND name = :name AND id <> :id",
                ["courseid" => $courseid, "name" => $name, "id" => $before->groupid])) {
            throw new moodle_exception("classgroupconflict", "koperedashboard_corporate");
        }
        // Do not change an externally configured group conversation.
        if (\core_message\api::get_conversation_by_area("core_group", "groups", $before->groupid, $context->id)) {
            throw new moodle_exception("classgroupconflict", "koperedashboard_corporate");
        }
        groups_update_group((object)[
            "id" => $before->groupid, "courseid" => $courseid, "name" => $name, "enablemessaging" => 0,
        ]);
    }
}
