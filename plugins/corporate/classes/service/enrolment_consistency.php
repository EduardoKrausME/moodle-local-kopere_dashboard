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
 * Read-only corporate reconciliation checks.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use koperedashboard_corporate\repository\enrolment_repository;

/**
 * Identify drift without treating native external records as corporate property.
 */
final class enrolment_consistency {
    /**
     * Inspect an authorized binding without mutating anything.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue.
     * @param int $userid User.
     * @return string
     */
    public function inspect(int $companyid, int $catalogid, int $userid): string {
        global $DB;
        $repo = new enrolment_repository();
        $course = $repo->catalog($companyid, $catalogid);
        $binding = $repo->binding($companyid, $catalogid, $userid);
        if (!$binding) {
            return "none";
        }
        try {
            $mapping = $DB->get_record("koperedashboard_corp_enrolinst", ["id" => $binding->instanceid]);
            if (!$mapping) {
                return "conflict";
            }
            $native = new enrolment_instance();
            $instance = $native->checked($mapping, (int)$course->id);
            $native->user_record($binding, $mapping, $instance);
            if (!$binding->status && $DB->record_exists("role_assignments", [
                "userid" => $binding->userid, "contextid" => \context_course::instance($course->id)->id,
                "roleid" => $mapping->roleid, "component" => "enrol_self", "itemid" => $instance->id,
            ])) {
                return "conflict";
            }
            $class = $repo->class_record($companyid, $catalogid, (int)$binding->classid);
            $groups = new enrolment_group();
            $groups->require_group($class, (int)$course->id);
            [$allocation, $lot] = (new enrolment_allocation())->owned($binding);
            $expected = $binding->status ? license_terms::COMMITTED
                : ($lot->reusable ? license_terms::RELEASED : license_terms::CONSUMED);
            if ((int)$allocation->status !== $expected) {
                return "conflict";
            }
            $present = $groups->owned($class, $binding, false);
            if ($binding->status && !$present) {
                return "missing";
            }
            if (!$binding->status && $present) {
                return "conflict";
            }
            return "ok";
        } catch (\moodle_exception $exception) {
            return "conflict";
        }
    }
}
