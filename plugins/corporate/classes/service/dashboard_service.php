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
 * Company dashboard aggregation and permissions.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\access\operational_access;
use koperedashboard_corporate\repository\company_repository;
use koperedashboard_corporate\repository\dashboard_repository;
use moodle_exception;

/**
 * Build a live, capability-filtered operational snapshot.
 */
final class dashboard_service {
    /**
     * Return a dashboard snapshot without persistent counters or shared caches.
     *
     * @param int $companyid Company.
     * @param int $catalogid Optional visible catalogue filter.
     * @param int $days Expiry horizon.
     * @return array
     */
    public function snapshot(int $companyid, int $catalogid = 0, int $days = 30): array {
        $access = new company_access();
        $access->require_access($companyid);
        $company = (new company_repository())->get($companyid);
        $repo = new dashboard_repository();
        $courses = $repo->courses($companyid);
        if ($catalogid && !isset($courses[$catalogid])) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        if (!in_array($days, [7, 30, 90], true)) {
            throw new moodle_exception("invalidfield", "koperedashboard_corporate");
        }
        $selected = $catalogid ? [$catalogid => $courses[$catalogid]] : $courses;
        $links = array_keys($selected);
        $now = time();
        $result = ["company" => (object)["id" => $company->id, "name" => $company->name, "status" => $company->status],
            "courses" => $courses, "selected" => $selected, "days" => $days];
        if ($access->can_manage($companyid, "manageusers")) {
            $result["members"] = $repo->members($companyid);
        }
        if ($access->can_manage($companyid, "managecatalog")) {
            $result["catalogue"] = count(array_filter($selected, static function($course) {
                return (int)$course->linkstatus === 1;
            }));
        }
        $classlinks = array_filter($selected, static function($course) {
            return operational_access::allowed((int)$course->id, "manageclasses");
        });
        $enrollinks = array_filter($selected, static function($course) {
            return operational_access::allowed((int)$course->id, "manageenrolments");
        });
        // Suppress whole-selection totals when any selected course is outside the native administrative scope.
        if ($access->can_manage($companyid, "manageclasses") && count($classlinks) === count($selected)) {
            $result["classes"] = array_sum($repo->counts($companyid, $links, "class"));
        }
        if ($access->can_manage($companyid, "manageenrolments") && count($enrollinks) === count($selected)) {
            $result["enrolments"] = $repo->counts($companyid, $links, "enrol");
            $sample = $repo->sample($companyid, $links);
            $checker = new enrolment_consistency();
            $result["checked"] = count($sample["records"]);
            $result["checktotal"] = $sample["total"];
            $result["conflicts"] = 0;
            foreach ($sample["records"] as $row) {
                $state = $checker->inspect($companyid, (int)$row->catalogid, (int)$row->userid);
                $result["conflicts"] += (int)($state !== "ok");
            }
        }
        if ($access->can_manage($companyid, "managelicenses")) {
            $result["licences"] = $this->licences($repo, $companyid, $selected, (bool)$company->status, $now, $days);
            $result["movements"] = $repo->movements($companyid, $links);
        }
        return $result;
    }

    /**
     * Aggregate valid finite lots separately from unlimited and unavailable lots.
     *
     * @param dashboard_repository $repo Scoped repository.
     * @param int $companyid Company.
     * @param array $courses Visible selected courses.
     * @param bool $enabled Company active.
     * @param int $now Current timestamp.
     * @param int $days Expiry horizon.
     * @return array
     */
    private function licences(dashboard_repository $repo, int $companyid, array $courses,
            bool $enabled, int $now, int $days): array {
        $totals = ["finitecapacity" => 0, "finiteused" => 0, "available" => 0, "unlimited" => 0,
            "unlimitedused" => 0, "unavailable" => 0, "unavailableused" => 0, "expiring" => 0, "invalid" => 0];
        foreach ($repo->lots($companyid, array_keys($courses)) as $lot) {
            $used = (int)$lot->usedunits;
            $valid = $enabled && (int)$courses[$lot->catalogid]->linkstatus === 1 && (int)$lot->status === 1
                && $now >= (int)$lot->validfrom && (!(int)$lot->validuntil || $now < (int)$lot->validuntil);
            if ((int)$lot->invalidunits || $used < 0 || (!$lot->unlimited && $used > (int)$lot->quantity)) {
                $totals["invalid"]++;
                $valid = false;
            }
            if (!$valid) {
                $totals["unavailable"]++;
                $totals["unavailableused"] += max(0, $used);
                continue;
            }
            if ($lot->validuntil && (int)$lot->validuntil <= $now + $days * DAYSECS) {
                $totals["expiring"]++;
            }
            if ($lot->unlimited) {
                $totals["unlimited"]++;
                $totals["unlimitedused"] += $used;
            } else {
                $totals["finitecapacity"] += (int)$lot->quantity;
                $totals["finiteused"] += $used;
                $totals["available"] += (int)$lot->quantity - $used;
            }
        }
        return $totals;
    }
}
