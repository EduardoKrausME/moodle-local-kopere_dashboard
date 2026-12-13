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
 * Corporate operational dashboard controller.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\output\dashboard_presentation;
use koperedashboard_corporate\repository\company_repository;
use koperedashboard_corporate\service\dashboard_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$access = new company_access();
if (!$access->can_view()) {
    throw new moodle_exception("accessdenied", "koperedashboard_corporate");
}
$context = context_system::instance();
$id = optional_param("companyid", 0, PARAM_INT);
$catalogid = optional_param("catalogid", 0, PARAM_INT);
$days = optional_param("days", 30, PARAM_INT);
$query = optional_param("companyquery", "", PARAM_TEXT);
$page = max(0, min(100000, optional_param("companypage", 0, PARAM_INT)));
if ($id) {
    $access->require_access($id);
}
$repo = new company_repository();
$result = $repo->search($query, -1, $page * 25, 25);
$companies = [];
foreach ($result["records"] as $company) {
    $companies[] = ["id" => $company->id, "name" => format_string($company->name, true, ["context" => $context]),
        "selected" => $id === (int)$company->id,
        "url" => new moodle_url("/local/kopere_dashboard/plugins/corporate/dashboard.php",
            ["companyid" => $company->id, "days" => $days, "companyquery" => $query, "companypage" => $page])];
}
if (!$id && $result["total"] === 1 && $companies) {
    $id = (int)$companies[0]["id"];
    $companies[0]["selected"] = true;
}
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/dashboard.php",
    ["companyid" => $id, "catalogid" => $catalogid, "days" => $days, "companyquery" => $query]);
$PAGE->set_context($context);
$PAGE->set_url($url, ["companypage" => $page]);
$PAGE->set_title(get_string("dashboard_title", "koperedashboard_corporate"));
$PAGE->add_body_class("local-kopere_dashboard");
$data = [
    "companyid" => $id, "companyquery" => $query, "companies" => $companies, "hascompany" => $id > 0,
    "searchurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/dashboard.php"),
    "companiesurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/companies.php"),
    "companypaging" => $OUTPUT->paging_bar($result["total"], $page, 25, $url, "companypage"),
    "days7" => $days === 7, "days30" => $days === 30, "days90" => $days === 90,
    "allcourses" => $catalogid === 0,
];
if ($id) {
    $snapshot = (new dashboard_service())->snapshot($id, $catalogid, $days);
    $data += (new dashboard_presentation())->prepare($snapshot);
    $data["courses"] = [];
    foreach ($snapshot["courses"] as $link => $course) {
        $data["courses"][] = ["id" => $link, "selected" => $link === $catalogid,
            "name" => format_string($course->fullname, true, ["context" => context_course::instance($course->id)])];
    }
}
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/dashboard", $data), true);
