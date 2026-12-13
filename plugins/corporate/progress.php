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
 * Academic progress listing.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\output\progress_presentation;
use koperedashboard_corporate\repository\company_repository;
use koperedashboard_corporate\repository\progress_repository;
use koperedashboard_corporate\service\progress_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$id = required_param("id", PARAM_INT);
(new company_access())->require_permission($id, "viewprogress");
$context = context_system::instance();
$company = (new company_repository())->get($id);
$repo = new progress_repository();
$courses = $repo->courses($id);
$catalogid = optional_param("catalogid", 0, PARAM_INT);
if (!$catalogid && $courses) {
    $catalogid = (int)array_key_first($courses);
}
$classid = optional_param("classid", 0, PARAM_INT);
$query = optional_param("q", "", PARAM_TEXT);
$page = max(0, min(100000, optional_param("page", 0, PARAM_INT)));
$days = optional_param("days", 30, PARAM_INT);
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/progress.php",
    ["id" => $id, "catalogid" => $catalogid, "classid" => $classid, "q" => $query, "days" => $days]);
$PAGE->set_context($context);
$PAGE->set_url($url, ["page" => $page]);
$PAGE->set_title(get_string("academicprogress", "koperedashboard_corporate"));
$PAGE->add_body_class("local-kopere_dashboard");
$data = [
    "id" => $id, "catalogid" => $catalogid, "q" => $query, "hascourse" => $catalogid > 0,
    "company" => format_string($company->name, true, ["context" => $context]),
    "searchurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/progress.php"),
    "dashboardurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/dashboard.php", ["companyid" => $id]),
    "courses" => [], "classes" => [], "allclasses" => !$classid,
    "days7" => $days === 7, "days30" => $days === 30, "days90" => $days === 90,
];
foreach ($courses as $link => $course) {
    $data["courses"][] = ["id" => $link, "selected" => $link === $catalogid,
        "name" => format_string($course->fullname, true, ["context" => context_course::instance($course->id)])];
}
if ($catalogid) {
    $course = $repo->course($id, $catalogid);
    foreach ($repo->classes($id, $catalogid, $course) as $class) {
        $data["classes"][] = ["id" => $class->id, "name" => $class->name, "selected" => (int)$class->id === $classid];
    }
    $result = (new progress_service())->page($id, $catalogid, $classid, $query, $page * 25, $days);
    $presentation = new progress_presentation();
    $data["rows"] = [];
    foreach ($result["rows"] as $row) {
        $data["rows"][] = $presentation->row($row, $id, $catalogid);
    }
    $data["total"] = $result["total"];
    $data["pagesize"] = count($result["rows"]);
    $data["summary"] = $result["summary"] + ["hasaverage" => $result["summary"]["average"] !== null];
    $mode = optional_param("consolidate", "", PARAM_ALPHA);
    if (in_array($mode, ["course", "company"], true)) {
        $summary = (new progress_service())->consolidated($id, $mode === "company" ? 0 : $catalogid,
            $mode === "company" ? 0 : $classid, $query, $days);
        $data["consolidated"] = $summary + ["hasaverage" => isset($summary["average"]),
            "wholecompany" => $mode === "company"];
    }
    $data["consolidatecourse"] = new moodle_url($url, ["consolidate" => "course"]);
    $data["consolidatecompany"] = new moodle_url($url, ["consolidate" => "company"]);
    $data["paging"] = $OUTPUT->paging_bar($result["total"], $page, 25, $url);
}
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/progress", $data), true);
