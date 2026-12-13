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
 * Company catalogue list and search.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\repository\catalog_repository;
use koperedashboard_corporate\repository\company_repository;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$context = context_system::instance();
$id = required_param("id", PARAM_INT);
$access = new company_access();
$access->require_permission($id, "managecatalog");
$company = (new company_repository())->get($id);
$query = optional_param("q", "", PARAM_TEXT);
$status = optional_param("status", -1, PARAM_INT);
$categoryid = max(0, optional_param("categoryid", 0, PARAM_INT));
$page = max(0, min(100000, optional_param("page", 0, PARAM_INT)));
$params = ["id" => $id, "q" => $query, "status" => $status, "categoryid" => $categoryid];
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/catalog.php", $params);
$PAGE->set_context($context);
$PAGE->set_url($url, ["page" => $page]);
$PAGE->add_body_class("local-kopere_dashboard");
$PAGE->set_title(get_string("catalog", "koperedashboard_corporate"));
$result = (new catalog_repository())->search($id, $query, $status, $categoryid, $page * 25);
$rows = [];
foreach ($result["records"] as $course) {
    $rows[] = [
        "fullname" => format_string($course->fullname, true, ["context" => context_course::instance($course->id)]),
        "shortname" => $course->shortname,
        "category" => format_string($course->categoryname, true, ["context" => context_coursecat::instance($course->category)]),
        "linked" => (bool)$course->linkid, "active" => (int)$course->linkstatus === 1,
        "editurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/catalog_edit.php",
            $params + ["page" => $page, "courseid" => $course->id]),
    ];
}
$categories = [];
$categoryoptions = $access->is_global_manager() ? core_course_category::make_categories_list() : $result["categories"];
foreach ($categoryoptions as $key => $label) {
    $categories[] = [
        "id" => $key,
        "label" => format_string($label, true, ["context" => context_coursecat::instance($key)]),
        "selected" => $categoryid === (int)$key,
    ];
}
$content = $OUTPUT->render_from_template("koperedashboard_corporate/catalog", [
    "name" => format_string($company->name, true, ["context" => $context]),
    "rows" => $rows, "id" => $id, "q" => $query,
    "categories" => $categories, "global" => $access->is_global_manager(),
    "allselected" => $status === -1, "activeselected" => $status === 1,
    "inactiveselected" => $status === 0, "unlinkedselected" => $status === -2,
    "canedit" => (int)$company->status === 1,
    "searchurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/catalog.php"),
    "bulkurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/catalog_edit.php", $params + ["page" => $page]),
    "companyurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/company.php", ["id" => $id]),
    "paging" => $OUTPUT->paging_bar($result["total"], $page, 25, $url),
]);
layout::page_render($context, $content, true);
