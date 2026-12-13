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
 * Edit catalogue links with native form.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\form\catalog_form;
use koperedashboard_corporate\repository\catalog_repository;
use koperedashboard_corporate\repository\company_repository;
use koperedashboard_corporate\service\catalog_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$context = context_system::instance();
$id = required_param("id", PARAM_INT);
$access = new company_access();
$access->require_permission($id, "managecatalog");
if (!(int)(new company_repository())->get($id)->status) {
    throw new moodle_exception("accessdenied", "koperedashboard_corporate");
}
$query = optional_param("q", "", PARAM_TEXT);
$status = optional_param("status", -1, PARAM_INT);
$categoryid = max(0, optional_param("categoryid", 0, PARAM_INT));
$page = max(0, min(100000, optional_param("page", 0, PARAM_INT)));
$courseid = optional_param("courseid", 0, PARAM_INT);
$params = ["id" => $id, "q" => $query, "status" => $status, "categoryid" => $categoryid, "page" => $page];
$list = new moodle_url("/local/kopere_dashboard/plugins/corporate/catalog.php", $params);
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/catalog_edit.php", $params + ["courseid" => $courseid]);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->add_body_class("local-kopere_dashboard");
$PAGE->set_title(get_string("catalogedit", "koperedashboard_corporate"));
$result = (new catalog_repository())->search($id, $query, $status, $categoryid, $page * 25);
$courses = [];
foreach ($result["records"] as $course) {
    if ($courseid && $courseid !== (int)$course->id) {
        continue;
    }
    $courses[] = [
        "id" => (int)$course->id,
        "label" => format_string($course->fullname, true, ["context" => context_course::instance($course->id)]),
        "linked" => (bool)$course->linkid,
    ];
}
if (!$courses) {
    redirect($list);
}
$form = new catalog_form($url, ["id" => $id, "courses" => $courses]);
if ($courseid) {
    $form->set_data((object)["selected_" . $courseid => 1]);
}
if ($form->is_cancelled()) {
    redirect($list);
}
if ($data = $form->get_data()) {
    require_sesskey();
    $selected = [];
    foreach ($courses as $course) {
        $key = "selected_" . $course["id"];
        if (!empty($data->$key)) {
            $selected[] = $course["id"];
        }
    }
    if (!in_array((int)$data->state, [0, 1], true)) {
        throw new moodle_exception("invalidfield", "koperedashboard_corporate");
    }
    (new catalog_service())->set_active($id, $selected, (bool)$data->state);
    redirect($list);
}
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/catalog_edit",
    ["form" => $form->render(), "listurl" => $list]), true);
