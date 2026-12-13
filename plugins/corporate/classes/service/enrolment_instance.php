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
 * Dedicated native enrolment instance ownership.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use context_course;
use koperedashboard_corporate\access\operational_access;
use moodle_exception;
use stdClass;

/**
 * Use closed self-enrolment instances, never shared manual instances.
 */
final class enrolment_instance {
    /**
     * Require native permissions and return an assignable student role.
     *
     * @param int $courseid Course.
     * @return int
     */
    public function require_native(int $courseid): int {
        global $DB;
        $context = context_course::instance($courseid);
        if (!operational_access::allowed($courseid, "manageenrolments")) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        foreach (["moodle/course:enrolconfig", "enrol/self:config", "enrol/self:manage",
                "moodle/course:managegroups", "moodle/role:assign"] as $capability) {
            require_capability($capability, $context);
        }
        $role = $DB->get_record("role", ["shortname" => "student", "archetype" => "student"]);
        if (!$role || !array_key_exists($role->id, get_assignable_roles($context)) || !enrol_is_enabled("self")) {
            throw new moodle_exception("corporateenrolnative", "koperedashboard_corporate");
        }
        return (int)$role->id;
    }

    /**
     * Check the stored instance and its closed configuration.
     *
     * @param stdClass $mapping Ownership record.
     * @param int $courseid Course.
     * @return stdClass
     */
    public function checked(stdClass $mapping, int $courseid): stdClass {
        global $DB;
        $instance = $DB->get_record("enrol", ["id" => $mapping->enrolid, "courseid" => $courseid, "enrol" => "self"]);
        if (!$instance || $instance->name !== $mapping->marker || (int)$instance->roleid !== (int)$mapping->roleid
                || (int)$instance->status !== ENROL_INSTANCE_ENABLED || empty($instance->password)
                || (int)$instance->customint6 !== 0 || (int)$instance->customint1 !== 0
                || (int)$instance->customint2 !== 0 || (int)$instance->customint5 !== 0
                || (int)$instance->enrolperiod !== 0 || (int)$instance->expirynotify !== 0
                || (int)$instance->enrolstartdate !== 0 || (int)$instance->enrolenddate !== 0
                || $DB->count_records("enrol", ["courseid" => $courseid, "enrol" => "self", "name" => $mapping->marker]) !== 1
                || !enrol_is_enabled("self")) {
            throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
        }
        return $instance;
    }

    /**
     * Find or create the dedicated instance under the corporate lock.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue.
     * @param int $courseid Course.
     * @return stdClass
     */
    public function ensure(int $companyid, int $catalogid, int $courseid): stdClass {
        global $DB;
        $roleid = $this->require_native($courseid);
        $mapping = $DB->get_record("koperedashboard_corp_enrolinst", ["catalogid" => $catalogid]);
        if ($mapping) {
            if ((int)$mapping->companyid !== $companyid || (int)$mapping->roleid !== $roleid) {
                throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
            }
            $this->checked($mapping, $courseid);
            return $mapping;
        }
        $plugin = enrol_get_plugin("self");
        if (!$plugin || !$plugin->can_add_instance($courseid)) {
            throw new moodle_exception("corporateenrolnative", "koperedashboard_corporate");
        }
        $marker = "corporate-" . $catalogid . "-" . bin2hex(random_bytes(16));
        $enrolid = $plugin->add_instance(get_course($courseid), [
            "name" => $marker, "roleid" => $roleid, "status" => ENROL_INSTANCE_ENABLED,
            "password" => bin2hex(random_bytes(24)), "customint1" => 0, "customint2" => 0,
            "customint3" => 0, "customint4" => 0, "customint5" => 0, "customint6" => 0,
            "enrolperiod" => 0, "expirynotify" => 0, "notifyall" => 0,
            "enrolstartdate" => 0, "enrolenddate" => 0,
        ]);
        if (!$enrolid) {
            throw new moodle_exception("corporateenrolnative", "koperedashboard_corporate");
        }
        $mapping = (object)["companyid" => $companyid, "catalogid" => $catalogid,
            "enrolid" => $enrolid, "marker" => $marker, "roleid" => $roleid, "timecreated" => time()];
        $mapping->id = $DB->insert_record("koperedashboard_corp_enrolinst", $mapping);
        $this->checked($mapping, $courseid);
        return $mapping;
    }

    /**
     * Verify exact owned user enrolment, including unmodified dates and status.
     *
     * @param stdClass $binding Corporate binding.
     * @param stdClass $mapping Instance mapping.
     * @param stdClass $instance Native instance.
     * @return stdClass
     */
    public function user_record(stdClass $binding, stdClass $mapping, stdClass $instance): stdClass {
        global $DB;
        if ((int)$binding->instanceid !== (int)$mapping->id || (int)$binding->catalogid !== (int)$mapping->catalogid
                || (int)$binding->companyid !== (int)$mapping->companyid) {
            throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
        }
        $record = $DB->get_record("user_enrolments",
            ["id" => $binding->ueid, "enrolid" => $instance->id, "userid" => $binding->userid]);
        $status = $binding->status ? ENROL_USER_ACTIVE : ENROL_USER_SUSPENDED;
        if (!$record || (int)$record->status !== $status || (int)$record->timestart !== 0 || (int)$record->timeend !== 0) {
            throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
        }
        $hasrole = $DB->record_exists("role_assignments", [
            "userid" => $binding->userid, "contextid" => context_course::instance($instance->courseid)->id,
            "roleid" => $mapping->roleid, "component" => "enrol_self", "itemid" => $instance->id,
        ]);
        $ownedroles = $DB->count_records("role_assignments", [
            "userid" => $binding->userid, "contextid" => context_course::instance($instance->courseid)->id,
            "component" => "enrol_self", "itemid" => $instance->id,
        ]);
        if ($hasrole !== (bool)$binding->status || $ownedroles !== (int)$binding->status) {
            throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
        }
        return $record;
    }
}
