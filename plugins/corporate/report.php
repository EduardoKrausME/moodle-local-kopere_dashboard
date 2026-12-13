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
 * Preview and filter corporate reports.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\report\operational_provider;
use koperedashboard_corporate\report\registry;
use koperedashboard_corporate\report\request;
use koperedashboard_corporate\repository\progress_repository;
use koperedashboard_corporate\service\certificate_service;
use koperedashboard_corporate\service\report_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$type = required_param("type", PARAM_ALPHA);
$filter = request::filters();
$id = $filter["companyid"];
$source = (new registry())->get($id, $type);
$service = new report_service();
$period = optional_param("period", -1, PARAM_INT);
if ($period !== -1) {
    if (!in_array($period, [0, 7, 30, 90, 365], true)) {
        throw new moodle_exception("invalidfield", "koperedashboard_corporate");
    }
    $now = time();
    $filter["from"] = $period ? $now - $period * DAYSECS : 0;
    $filter["until"] = $period ? $now + 1 : 0;
}
$filter = $service->filters($type, $filter);
$columns = optional_param_array("columns", [], PARAM_ALPHA);
$page = max(0, min(100000, optional_param("page", 0, PARAM_INT)));
$context = context_system::instance();
$params = request::params($filter) + ["type" => $type];
$urlparams = $params;
foreach ($columns as $index => $column) {
    $urlparams["columns[" . $index . "]"] = $column;
}
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/report.php", $urlparams);
$PAGE->set_context($context);
$PAGE->set_url($url, ["page" => $page]);
$PAGE->set_title(get_string("corporatereports", "koperedashboard_corporate"));
$PAGE->add_body_class("local-kopere_dashboard");
$courses = [];
$classes = [];
if ($source instanceof operational_provider) {
    $courses = $source->courses($id);
    if ($filter["catalogid"] && isset($courses[$filter["catalogid"]]) && in_array($type, ["classes", "enrolments"], true)) {
        $classes = $source->classes($id, $filter["catalogid"], (int)$courses[$filter["catalogid"]]->id);
    }
} else {
    $repo = new progress_repository($type === "certificates" ? "viewcertificates" : "viewprogress");
    $courses = $type === "certificates" ? (new certificate_service())->courses($id) : $repo->courses($id);
    if ($type === "grades") {
        $courses = array_filter($courses, static function($course) use ($id) {
            return (new \koperedashboard_corporate\service\academic_grade())->allowed($id, (int)$course->id);
        });
    }
    if ($filter["catalogid"] && isset($courses[$filter["catalogid"]])) {
        $classes = $repo->classes($id, $filter["catalogid"], $repo->course($id, $filter["catalogid"]));
    }
}
$data = ["id" => $id, "type" => $type, "catalogid" => $filter["catalogid"], "q" => $filter["query"],
    "title" => get_string("reporttype_" . $type, "koperedashboard_corporate"),
    "listurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/reports.php", ["id" => $id]),
    "searchurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/report.php"),
    "downloadurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/report_download.php"),
    "sesskey" => sesskey(), "courses" => [], "classes" => [], "columnchoices" => [], "statuses" => [],
    "periods" => [], "fields" => [], "headers" => [], "rows" => [], "hascourses" => $type !== "members",
    "allcourses" => !$filter["catalogid"], "allclasses" => !$filter["classid"],
    "showstatus" => !in_array($type, ["progress", "grades", "certificates", "movements"], true),
    "showperiod" => !in_array($type, ["progress", "grades", "licences"], true),
    "from" => $filter["from"], "until" => $filter["until"], "hasclasses" => (bool)$classes,
    "periodlabel" => $filter["from"] || $filter["until"]
        ? get_string("report_period", "koperedashboard_corporate") . ": "
            . ($filter["from"] ? userdate($filter["from"]) : get_string("all")) . " — "
            . ($filter["until"] ? userdate($filter["until"]) : get_string("all"))
        : get_string("all"),
    "canexport" => (new company_access())->can_manage($id, "exportreports")];
foreach ($courses as $link => $course) {
    $data["courses"][] = ["id" => $link, "selected" => $link === $filter["catalogid"],
        "name" => format_string($course->fullname, true, ["context" => context_course::instance($course->id)])];
}
foreach ($classes as $class) {
    $data["classes"][] = ["id" => $class->id, "selected" => (int)$class->id === $filter["classid"], "name" => $class->name];
}
foreach ([-1, 1, 0] as $status) {
    $data["statuses"][] = ["id" => $status, "selected" => $status === $filter["status"],
        "name" => get_string($status < 0 ? "all" : ($status ? "yes" : "no"))];
}
foreach ([0, 7, 30, 90, 365] as $days) {
    $data["periods"][] = ["id" => $days, "name" => $days ?: get_string("all")];
}
$labels = $service->selection($source->columns(), $columns);
foreach ($source->columns() as $key => $label) {
    $data["columnchoices"][] = ["key" => $key, "label" => $label, "checked" => isset($labels[$key])];
}
foreach ($params as $key => $value) {
    $data["fields"][] = ["key" => $key, "value" => $value];
}
try {
    $snapshot = $service->snapshot($type, $filter, array_keys($labels));
    $data["total"] = $snapshot["total"];
    $data["documents"] = count($snapshot["documents"]);
    $data["showzip"] = $type === "certificates" && $data["documents"] > 0 && $data["documents"] <= 50;
    $data["showpdf"] = $snapshot["total"] <= 100;
    $data["headers"] = array_values($snapshot["columns"]);
    foreach (array_slice($snapshot["rows"], $page * 25, 25) as $row) {
        $data["rows"][] = ["cells" => array_values($row)];
    }
    $data["paging"] = $OUTPUT->paging_bar($snapshot["total"], $page, 25, $url);
    $data["ready"] = true;
} catch (moodle_exception $exception) {
    if ($exception->errorcode !== "report_limit") {
        throw $exception;
    }
    $data["limited"] = true;
}
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/report", $data), true);
