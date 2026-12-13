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
 * Search and list corporate classes.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\repository\class_repository;
use koperedashboard_corporate\repository\company_repository;
use koperedashboard_corporate\service\class_group;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$id = required_param("id", PARAM_INT);
$access = new company_access();
$access->require_permission($id, "manageclasses");
$context = context_system::instance();
$company = (new company_repository())->get($id);
$repo = new class_repository();
$catalogid = optional_param("catalogid", 0, PARAM_INT);
$query = optional_param("q", "", PARAM_TEXT);
$status = optional_param("status", -1, PARAM_INT);
$page = max(0, min(100000, optional_param("page", 0, PARAM_INT)));
$options = $repo->courses($id);
if (!$catalogid && $options) {
    $catalogid = (int)array_key_first($options);
}
$params = ["id" => $id, "catalogid" => $catalogid, "q" => $query, "status" => $status];
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/classes.php", $params);
$PAGE->set_context($context);
$PAGE->set_url($url, ["page" => $page]);
$PAGE->set_title(get_string("classes", "koperedashboard_corporate"));
$PAGE->add_body_class("local-kopere_dashboard");
$courses = [];
foreach ($options as $key => $name) {
    $courses[] = ["id" => $key, "name" => $name, "selected" => $catalogid === (int)$key];
}
$rows = [];
$total = 0;
$cancreate = false;
if ($catalogid) {
    $catalog = $repo->catalog($id, $catalogid);
    $cancreate = $catalog->catalogstatus && $catalog->companystatus
        && has_capability("moodle/course:managegroups", context_course::instance($catalog->id));
    $result = $repo->search($id, $catalogid, $query, $status, $page * 25);
    $total = $result["total"];
    $groups = new class_group();
    foreach ($result["records"] as $record) {
        $rows[] = [
            "name" => $record->name, "code" => $record->idnumber,
            "capacity" => $record->capacity,
            "start" => $record->timestart ? userdate($record->timestart)
                : get_string("licensenolimit", "koperedashboard_corporate"),
            "end" => $record->timeend ? userdate($record->timeend) : get_string("licensenolimit", "koperedashboard_corporate"),
            "active" => (bool)$record->status,
            "consistency" => get_string("classgroup_" . $groups->consistency($record, (int)$catalog->id),
                "koperedashboard_corporate"),
            "viewurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/class.php",
                ["id" => $id, "classid" => $record->id]),
        ];
    }
}
$content = $OUTPUT->render_from_template("koperedashboard_corporate/classes", [
    "name" => format_string($company->name, true, ["context" => $context]),
    "id" => $id, "q" => $query, "courses" => $courses, "rows" => $rows, "cancreate" => $cancreate,
    "allselected" => $status === -1, "activeselected" => $status === 1, "inactiveselected" => $status === 0,
    "searchurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/classes.php"),
    "companyurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/company.php", ["id" => $id]),
    "createurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/class_edit.php",
        ["id" => $id, "catalogid" => $catalogid]),
    "paging" => $OUTPUT->paging_bar($total, $page, 25, $url),
]);
layout::page_render($context, $content, true);
