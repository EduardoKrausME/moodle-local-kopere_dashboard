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
 * List company licence lots.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\output\license_presentation;
use koperedashboard_corporate\repository\company_repository;
use koperedashboard_corporate\repository\license_repository;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$id = required_param("id", PARAM_INT);
$access = new company_access();
$access->require_permission($id, "managelicenses");
$context = context_system::instance();
$company = (new company_repository())->get($id);
$repository = new license_repository();
$catalogid = optional_param("catalogid", 0, PARAM_INT);
$page = max(0, min(100000, optional_param("page", 0, PARAM_INT)));
$options = $repository->courses($id);
if (!$catalogid && $options) {
    $catalogid = (int)array_key_first($options);
}
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/licenses.php", ["id" => $id, "catalogid" => $catalogid]);
$PAGE->set_context($context);
$PAGE->set_url($url, ["page" => $page]);
$PAGE->add_body_class("local-kopere_dashboard");
$PAGE->set_title(get_string("licenses", "koperedashboard_corporate"));
$courses = [];
foreach ($options as $key => $name) {
    $courses[] = ["id" => $key, "name" => $name, "selected" => $catalogid === (int)$key];
}
$rows = [];
$total = 0;
$cancreate = false;
$canedit = $access->is_global_manager() && (int)$company->status === 1;
if ($catalogid) {
    $catalog = $repository->catalog($id, $catalogid);
    $cancreate = $canedit && (bool)$catalog->catalogstatus;
    $result = $repository->page($id, $catalogid, $page * 25);
    $total = $result["total"];
    $now = time();
    foreach ($result["records"] as $lot) {
        $balance = $repository->balance($id, (int)$lot->id, $now);
        $rows[] = license_presentation::terms($lot) + [
            "lotid" => $lot->id,
            "used" => $balance["used"],
            "available" => $balance["unlimited"] ? get_string("licenseunlimited", "koperedashboard_corporate")
                : (string)$balance["available"],
            "overcommitted" => $balance["overcommitted"],
            "valid" => $balance["valid"],
            "editurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/license_edit.php",
                ["id" => $id, "catalogid" => $catalogid, "licenseid" => $lot->id]),
            "historyurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/license_history.php",
                ["id" => $id, "licenseid" => $lot->id]),
        ];
    }
}
$content = $OUTPUT->render_from_template("koperedashboard_corporate/licenses", [
    "name" => format_string($company->name, true, ["context" => $context]),
    "id" => $id, "courses" => $courses, "rows" => $rows, "cancreate" => $cancreate, "canedit" => $canedit,
    "searchurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/licenses.php"),
    "companyurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/company.php", ["id" => $id]),
    "createurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/license_edit.php",
        ["id" => $id, "catalogid" => $catalogid]),
    "paging" => $OUTPUT->paging_bar($total, $page, 25, $url),
]);
layout::page_render($context, $content, true);
