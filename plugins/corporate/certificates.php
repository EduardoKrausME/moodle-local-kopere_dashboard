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
 * Corporate certificate listing controller.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\output\certificate_presentation;
use koperedashboard_corporate\repository\company_repository;
use koperedashboard_corporate\repository\progress_repository;
use koperedashboard_corporate\service\certificate_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$id = required_param("id", PARAM_INT);
(new company_access())->require_permission($id, "viewcertificates");
$catalogid = optional_param("catalogid", 0, PARAM_INT);
$classid = optional_param("classid", 0, PARAM_INT);
$query = optional_param("q", "", PARAM_TEXT);
$days = optional_param("days", 0, PARAM_INT);
$page = max(0, min(100000, optional_param("page", 0, PARAM_INT)));
if (!in_array($days, [0, 7, 30, 90, 365], true)) {
    throw new moodle_exception("invalidfield", "koperedashboard_corporate");
}
$service = new certificate_service();
$courses = $service->courses($id);
$context = context_system::instance();
$company = (new company_repository())->get($id);
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/certificates.php",
    ["id" => $id, "catalogid" => $catalogid, "classid" => $classid, "q" => $query, "days" => $days]);
$PAGE->set_context($context);
$PAGE->set_url($url, ["page" => $page]);
$PAGE->set_title(get_string("corporatecertificates", "koperedashboard_corporate"));
$PAGE->add_body_class("local-kopere_dashboard");
$data = ["id" => $id, "q" => $query, "catalogid" => $catalogid,
    "company" => format_string($company->name, true, ["context" => $context]),
    "searchurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/certificates.php"),
    "dashboardurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/dashboard.php", ["companyid" => $id]),
    "courses" => [], "classes" => [], "periods" => [], "allcourses" => !$catalogid, "allclasses" => !$classid];
foreach ($courses as $link => $course) {
    $data["courses"][] = ["id" => $link, "selected" => $link === $catalogid,
        "name" => format_string($course->fullname, true, ["context" => context_course::instance($course->id)])];
}
if ($catalogid && isset($courses[$catalogid])) {
    $repo = new progress_repository("viewcertificates");
    foreach ($repo->classes($id, $catalogid, $repo->course($id, $catalogid)) as $class) {
        $data["classes"][] = ["id" => $class->id, "name" => $class->name, "selected" => (int)$class->id === $classid];
    }
}
foreach ([0, 7, 30, 90, 365] as $period) {
    $data["periods"][] = ["id" => $period, "selected" => $period === $days,
        "name" => $period ?: get_string("all")];
}
$now = time();
$result = $service->listing($id, $catalogid, $classid, $query, $days ? $now - $days * DAYSECS : 0, $now + 1, $page * 25);
$data += $result;
$presentation = new certificate_presentation();
$data["rows"] = [];
foreach ($result["rows"] as $row) {
    $data["rows"][] = $presentation->row($id, $row);
}
$data["paging"] = $OUTPUT->paging_bar($result["total"], $page, 25, $url);
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/certificates", $data), true);
