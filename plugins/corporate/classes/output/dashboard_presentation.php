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
 * Dashboard template preparation.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\output;

use context_course;
use context_system;
use koperedashboard_corporate\access\company_access;
use moodle_url;

/**
 * Prepare escaped template fields, accessible bars and authorized shortcuts.
 */
final class dashboard_presentation {
    /**
     * Format a scoped operational snapshot.
     *
     * @param array $snapshot Dashboard snapshot.
     * @return array
     */
    public function prepare(array $snapshot): array {
        $company = $snapshot["company"];
        $id = (int)$company->id;
        $component = "koperedashboard_corporate";
        $metrics = [];
        foreach (["members", "catalogue", "classes"] as $key) {
            if (array_key_exists($key, $snapshot)) {
                $metrics[] = ["label" => get_string("dashboard_" . $key, $component), "value" => $snapshot[$key]];
            }
        }
        $ranking = [];
        if (isset($snapshot["enrolments"])) {
            $metrics[] = ["label" => get_string("dashboard_enrolments", $component),
                "value" => array_sum($snapshot["enrolments"])];
            $counts = $snapshot["enrolments"];
            arsort($counts, SORT_NUMERIC);
            $max = max(1, ...array_values($counts ?: [0]));
            foreach (array_slice($counts, 0, 10, true) as $link => $count) {
                $course = $snapshot["selected"][$link];
                $ranking[] = ["name" => format_string($course->fullname, true,
                    ["context" => context_course::instance($course->id)]), "count" => $count,
                    "percent" => (int)round(100 * $count / $max)];
            }
        }
        $licences = $snapshot["licences"] ?? null;
        if ($licences !== null) {
            foreach (["finitecapacity", "available", "unlimited"] as $key) {
                $metrics[] = ["label" => get_string("dashboard_" . $key, $component), "value" => $licences[$key]];
            }
            $licences["hasfinite"] = $licences["finitecapacity"] > 0;
            $licences["percent"] = $licences["hasfinite"]
                ? (int)round(100 * $licences["finiteused"] / $licences["finitecapacity"]) : 0;
        }
        $movements = [];
        $actions = ["created", "updated", "activated", "deactivated", "allocated", "released", "consumed", "resumed"];
        foreach ($snapshot["movements"] ?? [] as $movement) {
            $course = $snapshot["selected"][$movement->catalogid];
            $movements[] = ["action" => in_array($movement->action, $actions, true)
                ? get_string("licenseaction_" . $movement->action, $component)
                : get_string("dashboard_unknownmovement", $component),
                "course" => format_string($course->fullname, true, ["context" => context_course::instance($course->id)]),
                "date" => userdate($movement->timecreated)];
        }
        return [
            "companyname" => format_string($company->name, true, ["context" => context_system::instance()]),
            "inactivecompany" => !(bool)$company->status,
            "metrics" => $metrics,
            "ranking" => $ranking,
            "showranking" => isset($snapshot["enrolments"]),
            "licences" => $licences,
            "showmovements" => isset($snapshot["movements"]),
            "movements" => $movements,
            "showchecks" => isset($snapshot["checked"]),
            "checked" => $snapshot["checked"] ?? 0,
            "checktotal" => $snapshot["checktotal"] ?? 0,
            "conflicts" => $snapshot["conflicts"] ?? 0,
            "shortcuts" => $this->shortcuts($id),
        ];
    }

    /**
     * Return links only for currently authorized operations.
     *
     * @param int $companyid Company.
     * @return array
     */
    private function shortcuts(int $companyid): array {
        $access = new company_access();
        $access->require_access($companyid);
        $links = [["label" => get_string("company", "koperedashboard_corporate"),
            "url" => new moodle_url("/local/kopere_dashboard/plugins/corporate/company.php", ["id" => $companyid])]];
        $pages = [
            "manageusers" => ["members", "members"],
            "managemanagers" => ["managers", "managers"],
            "managecatalog" => ["catalog", "catalog"],
            "manageclasses" => ["classes", "classes"],
            "managelicenses" => ["licenses", "licenses"],
            "manageenrolments" => ["enrolments", "corporateenrolments"],
            "viewprogress" => ["progress", "academicprogress"],
            "viewcertificates" => ["certificates", "corporatecertificates"],
            "exportreports" => ["reports", "corporatereports"],
            "managenotifications" => ["notifications", "corporatenotifications"],
        ];
        foreach ($pages as $operation => [$page, $label]) {
            if ($access->can_manage($companyid, $operation)) {
                $links[] = ["label" => get_string($label, "koperedashboard_corporate"),
                    "url" => new moodle_url("/local/kopere_dashboard/plugins/corporate/" . $page . ".php",
                        ["id" => $companyid])];
            }
        }
        if ((new \koperedashboard_corporate\commercial\access())->can_open($companyid)) {
            $links[] = ["label" => get_string("corporatecommerce", "koperedashboard_corporate"),
                "url" => new moodle_url("/local/kopere_dashboard/plugins/corporate/commerce.php", ["id" => $companyid])];
        }
        return $links;
    }
}
