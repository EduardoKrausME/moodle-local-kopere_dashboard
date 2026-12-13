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
 * Scoped corporate company list.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\repository\company_repository;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$context = context_system::instance();
$access = new company_access();
if (!$access->can_view()) {
    throw new moodle_exception("accessdenied", "koperedashboard_corporate");
}
$query = optional_param("q", "", PARAM_TEXT);
$status = optional_param("status", -1, PARAM_INT);
$status = in_array($status, [-1, 0, 1], true) ? $status : -1;
$page = max(0, min(100000, optional_param("page", 0, PARAM_INT)));
$perpage = 25;
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/companies.php", ["q" => $query, "status" => $status]);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->add_body_class("local-kopere_dashboard");
$PAGE->set_title(get_string("companies", "koperedashboard_corporate"));
$result = (new company_repository())->search($query, $status, $page * $perpage, $perpage);
$rows = [];
foreach ($result["records"] as $company) {
    $rows[] = [
        "name" => format_string($company->name, true, ["context" => $context]),
        "idnumber" => $company->idnumber,
        "active" => (int)$company->status === 1,
        "url" => new moodle_url("/local/kopere_dashboard/plugins/corporate/company.php", ["id" => $company->id]),
    ];
}
$content = $OUTPUT->render_from_template("koperedashboard_corporate/companies", [
    "rows" => $rows,
    "q" => $query,
    "allselected" => $status === -1,
    "activeselected" => $status === 1,
    "inactiveselected" => $status === 0,
    "cancreate" => $access->can_create(),
    "listurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/companies.php"),
    "createurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/company_edit.php"),
    "fieldsurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/customfields.php"),
    "paging" => $OUTPUT->paging_bar($result["total"], $page, $perpage, $url),
]);
layout::page_render($context, $content, true);
