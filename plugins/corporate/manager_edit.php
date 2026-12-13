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
 * Edit company manager authorization.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\form\manager_form;
use koperedashboard_corporate\repository\grant_repository;
use koperedashboard_corporate\service\manager_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$context = context_system::instance();
$id = required_param("id", PARAM_INT);
$userid = required_param("userid", PARAM_INT);
$service = new manager_service();
$service->require_target($id, $userid);
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/manager_edit.php", ["id" => $id, "userid" => $userid]);
$list = new moodle_url("/local/kopere_dashboard/plugins/corporate/managers.php", ["id" => $id]);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->add_body_class("local-kopere_dashboard");
$PAGE->set_title(get_string("editmanager", "koperedashboard_corporate"));
$form = new manager_form($url, ["companyid" => $id, "userid" => $userid]);
$defaults = ["id" => $id, "userid" => $userid];
$permissions = (new grant_repository())->active_permissions($id, $userid);
foreach ($service->delegable($id) as $key => $capability) {
    $defaults[$key] = (int)in_array($key, $permissions, true);
}
$form->set_data((object)$defaults);
if ($form->is_cancelled()) {
    redirect($list);
}
if ($data = $form->get_data()) {
    require_sesskey();
    $selected = [];
    foreach ($service->delegable($id) as $key => $capability) {
        if (!empty($data->$key)) {
            $selected[] = $key;
        }
    }
    $service->save($id, $userid, $selected);
    redirect($list);
}
$user = $DB->get_record("user", ["id" => $userid], "*", MUST_EXIST);
$content = $OUTPUT->render_from_template("koperedashboard_corporate/manager_edit", [
    "name" => fullname($user), "form" => $form->render(), "listurl" => $list,
]);
layout::page_render($context, $content, true);
