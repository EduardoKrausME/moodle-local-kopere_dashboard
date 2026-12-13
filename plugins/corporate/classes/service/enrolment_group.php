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
 * Owned corporate group memberships.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use moodle_exception;
use stdClass;

/**
 * Never adopt or remove a group membership created by another component.
 */
final class enrolment_group {
    /**
     * Require a consistent owned group.
     *
     * @param stdClass $class Class.
     * @param int $courseid Course.
     */
    public function require_group(stdClass $class, int $courseid): void {
        if ((new class_group())->consistency($class, $courseid) !== "ok") {
            throw new moodle_exception("classgroupconflict", "koperedashboard_corporate");
        }
    }

    /**
     * Check target capacity, including external members and missing projections.
     *
     * @param stdClass $class Class.
     * @param int $additional Additional seats.
     */
    public function require_capacity(stdClass $class, int $additional): void {
        global $DB;
        $used = $DB->count_records("groups_members", ["groupid" => $class->groupid]);
        $used += $DB->count_records_sql("SELECT COUNT(1) FROM {koperedashboard_corp_enrol} b
            WHERE b.classid = :classid AND b.status = 1 AND NOT EXISTS (
                SELECT 1 FROM {groups_members} gm WHERE gm.groupid = :groupid AND gm.userid = b.userid)",
            ["classid" => $class->id, "groupid" => $class->groupid]);
        if ($used + $additional > (int)$class->capacity) {
            throw new moodle_exception("corporateclasscapacity", "koperedashboard_corporate");
        }
    }

    /**
     * Check exact component and binding ownership of the group membership.
     *
     * @param stdClass $class Class.
     * @param stdClass $binding Binding.
     * @param bool $required Whether it must exist.
     * @return bool
     */
    public function owned(stdClass $class, stdClass $binding, bool $required): bool {
        global $DB;
        $member = $DB->get_record("groups_members", ["groupid" => $class->groupid, "userid" => $binding->userid]);
        if (!$member) {
            if ($required) {
                throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
            }
            return false;
        }
        if ($member->component !== "koperedashboard_corporate" || (int)$member->itemid !== (int)$binding->id) {
            throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
        }
        return true;
    }

    /**
     * Add only a new membership or a previously owned membership.
     *
     * @param stdClass $class Class.
     * @param stdClass $binding Binding.
     */
    public function add(stdClass $class, stdClass $binding): void {
        global $CFG;
        require_once($CFG->dirroot . "/group/lib.php");
        if (!$this->owned($class, $binding, false)
                && !groups_add_member($class->groupid, $binding->userid, "koperedashboard_corporate", $binding->id)) {
            throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
        }
        $this->owned($class, $binding, true);
    }

    /**
     * Remove only a verified owned membership.
     *
     * @param stdClass $class Class.
     * @param stdClass $binding Binding.
     */
    public function remove(stdClass $class, stdClass $binding): void {
        global $CFG;
        require_once($CFG->dirroot . "/group/lib.php");
        if ($this->owned($class, $binding, false) && !groups_remove_member($class->groupid, $binding->userid)) {
            throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
        }
    }
}
