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
 * Edit a company class using Moodle forms.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\form\class_form;
use koperedashboard_corporate\repository\class_repository;
use koperedashboard_corporate\service\class_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$id = required_param("id", PARAM_INT);
$catalogid = required_param("catalogid", PARAM_INT);
$classid = optional_param("classid", 0, PARAM_INT);
$repository = new class_repository();
$catalog = $repository->catalog($id, $catalogid);
$context = context_system::instance();
require_capability("moodle/course:managegroups", context_course::instance($catalog->id));
if (!$catalog->companystatus || (!$classid && !$catalog->catalogstatus)) {
    throw new moodle_exception("accessdenied", "koperedashboard_corporate");
}
$record = $classid ? $repository->get($id, $classid) : (object)[
    "catalogid" => $catalogid, "name" => "", "idnumber" => "", "description" => "",
    "capacity" => 0, "timestart" => 0, "timeend" => 0, "status" => 1, "revision" => 0,
];
if ((int)$record->catalogid !== $catalogid) {
    throw new moodle_exception("accessdenied", "koperedashboard_corporate");
}
$params = ["id" => $id, "catalogid" => $catalogid, "classid" => $classid];
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/class_edit.php", $params);
$list = new moodle_url("/local/kopere_dashboard/plugins/corporate/classes.php", ["id" => $id, "catalogid" => $catalogid]);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_title(get_string("classedit", "koperedashboard_corporate"));
$PAGE->add_body_class("local-kopere_dashboard");
$form = new class_form($url);
$defaults = clone $record;
$defaults->id = $id;
$defaults->classid = $classid;
$form->set_data($defaults);
if ($form->is_cancelled()) {
    redirect($list);
}
if ($data = $form->get_data()) {
    require_sesskey();
    if ((int)$data->id !== $id || (int)$data->catalogid !== $catalogid || (int)$data->classid !== $classid) {
        throw new moodle_exception("accessdenied", "koperedashboard_corporate");
    }
    $saved = (new class_service())->save($id, $catalogid, $classid, $data, (int)$data->revision);
    redirect(new moodle_url("/local/kopere_dashboard/plugins/corporate/class.php", ["id" => $id, "classid" => $saved]));
}
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/class_edit", [
    "form" => $form->render(), "listurl" => $list,
]), true);
