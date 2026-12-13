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
 * Verify native enrolment ownership for notification rules.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\notification;

use context_course;
use koperedashboard_corporate\service\enrolment_allocation;
use koperedashboard_corporate\service\enrolment_group;
use koperedashboard_corporate\service\enrolment_instance;
use koperedashboard_corporate\service\license_terms;
use stdClass;

/**
 * Reuse native ownership checks without interactive company permission calls.
 */
final class binding_access {
    /**
     * Check the active participant account and company membership.
     *
     * @param stdClass $binding Corporate binding.
     * @return bool
     */
    public function member(stdClass $binding): bool {
        global $DB;
        return (bool)(new recipient_access())->user((int)$binding->userid)
            && !is_siteadmin($binding->userid)
            && $DB->record_exists("koperedashboard_corp_member",
                ["companyid" => $binding->companyid, "userid" => $binding->userid, "status" => 1]);
    }

    /**
     * Check class ownership and all native enrolment projections without mutation.
     *
     * @param stdClass $binding Corporate binding.
     * @param stdClass $course Course.
     * @return stdClass|false
     */
    public function consistent(stdClass $binding, stdClass $course) {
        global $DB;
        try {
            $mapping = $DB->get_record("koperedashboard_corp_enrolinst",
                ["id" => $binding->instanceid, "companyid" => $binding->companyid, "catalogid" => $binding->catalogid]);
            $class = $DB->get_record("koperedashboard_corp_class",
                ["id" => $binding->classid, "companyid" => $binding->companyid, "catalogid" => $binding->catalogid]);
            if (!$mapping || !$class) {
                return false;
            }
            $native = new enrolment_instance();
            $instance = $native->checked($mapping, (int)$course->id);
            $native->user_record($binding, $mapping, $instance);
            $groups = new enrolment_group();
            $groups->require_group($class, (int)$course->id);
            [$allocation, $lot] = (new enrolment_allocation())->owned($binding);
            $expected = $binding->status ? license_terms::COMMITTED
                : ($lot->reusable ? license_terms::RELEASED : license_terms::CONSUMED);
            if ((int)$allocation->status !== $expected || $groups->owned($class, $binding, false) !== (bool)$binding->status) {
                return false;
            }
            if (!$binding->status && $DB->record_exists("role_assignments", [
                "userid" => $binding->userid, "contextid" => context_course::instance($course->id)->id,
                "roleid" => $mapping->roleid, "component" => "enrol_self", "itemid" => $instance->id,
            ])) {
                return false;
            }
            return $class;
        } catch (\moodle_exception $exception) {
            return false;
        }
    }

    /**
     * Verify an active native participant before reading their own academic state.
     *
     * @param stdClass $binding Binding.
     * @param stdClass $course Course.
     * @return stdClass|false
     */
    public function active(stdClass $binding, stdClass $course) {
        if (!$binding->status || !$this->member($binding)
                || !is_enrolled(context_course::instance($course->id), $binding->userid, "", true)
                || !\core_course_category::can_view_course_info($course, (int)$binding->userid)
                || !can_access_course($course, (int)$binding->userid, "", true)) {
            return false;
        }
        return $this->consistent($binding, $course);
    }
}
