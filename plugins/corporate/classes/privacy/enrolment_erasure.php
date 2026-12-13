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
 * Erase corporate enrolment ownership and preserve academic records.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\privacy;

use koperedashboard_corporate\service\class_group;
use koperedashboard_corporate\service\license_terms;
use stdClass;

/**
 * Remove personal ownership and conservatively retain accounting.
 */
final class enrolment_erasure {
    /**
     * Erase approved user data under the shared corporate lock.
     *
     * @param array|null $userids Approved users, null for all.
     */
    public static function erase(?array $userids): void {
        global $DB;
        if ($userids === []) {
            return;
        }
        $where = "userid IS NOT NULL";
        $params = [];
        if ($userids !== null) {
            [$sql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $where = "userid " . $sql;
        }
        $records = $DB->get_records_select("koperedashboard_corp_enrol", $where, $params);
        foreach ($records as $binding) {
            self::detach_native($binding);
        }
        $DB->set_field_select("koperedashboard_corp_alloc", "status", license_terms::CONSUMED,
            $where . " AND status = :committed", $params + ["committed" => license_terms::COMMITTED]);
        $DB->set_field_select("koperedashboard_corp_alloc", "userid", null, $where, $params);
        $DB->delete_records_select("koperedashboard_corp_enrol", $where, $params);
    }

    /**
     * Suspend only exact native records and remove only exact owned group links.
     * Core privacy retains authority over native records whose ownership cannot be verified.
     *
     * @param stdClass $binding Corporate binding.
     */
    private static function detach_native(stdClass $binding): void {
        global $DB, $CFG;
        $mapping = $DB->get_record("koperedashboard_corp_enrolinst", ["id" => $binding->instanceid,
            "companyid" => $binding->companyid, "catalogid" => $binding->catalogid]);
        $catalog = $DB->get_record("koperedashboard_corp_course",
            ["id" => $binding->catalogid, "companyid" => $binding->companyid]);
        if (!$mapping || !$catalog) {
            return;
        }
        $instance = $DB->get_record("enrol",
            ["id" => $mapping->enrolid, "courseid" => $catalog->courseid, "enrol" => "self", "name" => $mapping->marker]);
        $ue = $instance ? $DB->get_record("user_enrolments",
            ["id" => $binding->ueid, "enrolid" => $instance->id, "userid" => $binding->userid]) : false;
        if ($ue && (int)$ue->status === ENROL_USER_ACTIVE && ($plugin = enrol_get_plugin("self"))) {
            $plugin->update_user_enrol($instance, $binding->userid, ENROL_USER_SUSPENDED);
        }
        if ($ue && $DB->record_exists("course", ["id" => $catalog->courseid])) {
            role_unassign($mapping->roleid, $binding->userid, \context_course::instance($catalog->courseid)->id,
                "enrol_self", $instance->id);
        }
        $class = $DB->get_record("koperedashboard_corp_class",
            ["id" => $binding->classid, "companyid" => $binding->companyid, "catalogid" => $binding->catalogid]);
        if ($class && (new class_group())->consistency($class, (int)$catalog->courseid) === "ok"
                && $DB->record_exists("groups_members", ["groupid" => $class->groupid, "userid" => $binding->userid,
                    "component" => "koperedashboard_corporate", "itemid" => $binding->id])) {
            require_once($CFG->dirroot . "/group/lib.php");
            groups_remove_member($class->groupid, $binding->userid);
        }
    }
}
