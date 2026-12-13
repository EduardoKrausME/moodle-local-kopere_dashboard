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
use stdClass;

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
        $binding = (new enrolment_repository())->binding($companyid, $catalogid, $userid);
        return $binding ? $this->inspect_record($binding) : "none";
    }

    /**
     * Inspect a stored binding internally; user-facing callers must use inspect().
     *
     * @param stdClass $binding Stored binding.
     * @return string
     */
    public function inspect_record(stdClass $binding): string {
        global $DB;
        try {
            $catalog = $DB->get_record("koperedashboard_corp_course", [
                "id" => $binding->catalogid, "companyid" => $binding->companyid,
            ]);
            $mapping = $DB->get_record("koperedashboard_corp_enrolinst", [
                "id" => $binding->instanceid, "companyid" => $binding->companyid, "catalogid" => $binding->catalogid,
            ]);
            $class = $DB->get_record("koperedashboard_corp_class", [
                "id" => $binding->classid, "companyid" => $binding->companyid, "catalogid" => $binding->catalogid,
            ]);
            if (!$catalog || !$mapping || !$class || !in_array((int)$binding->status, [0, 1], true)
                    || !$DB->record_exists("course", ["id" => $catalog->courseid])) {
                return "conflict";
            }
            $courseid = (int)$catalog->courseid;
            $native = new enrolment_instance();
            $instance = $native->checked($mapping, $courseid);
            $native->user_record($binding, $mapping, $instance);
            $groups = new enrolment_group();
            $groups->require_group($class, $courseid);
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
            if (!$binding->status) {
                return "ok";
            }
            if (!$DB->record_exists("user", [
                    "id" => $binding->userid, "deleted" => 0, "suspended" => 0, "confirmed" => 1,
                ]) || isguestuser($binding->userid) || is_siteadmin($binding->userid)
                    || !$DB->record_exists("koperedashboard_corp_member", [
                        "companyid" => $binding->companyid, "userid" => $binding->userid, "status" => 1,
                    ])) {
                return "restricted";
            }
            // Frozen lots (including refunds) retain existing academic access.
            if ((int)$lot->status === 1 && (int)$lot->validuntil > 0 && time() >= (int)$lot->validuntil) {
                return "expired";
            }
            if (!$catalog->status || !$class->status || ($class->timeend && time() >= $class->timeend)
                    || !$DB->record_exists("koperedashboard_corp_company", ["id" => $binding->companyid, "status" => 1])) {
                return "restricted";
            }
            return "ok";
        } catch (\moodle_exception $exception) {
            return "conflict";
        }
    }
}
