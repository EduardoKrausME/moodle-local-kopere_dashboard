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
 * Create a new corporate user.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\form\member_create_form;
use koperedashboard_corporate\service\member_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$context = context_system::instance();
$id = required_param("id", PARAM_INT);
$access = new company_access();
$access->require_permission($id, "manageusers");
if (!$access->is_global_manager()) {
    throw new moodle_exception("accessdenied", "koperedashboard_corporate");
}
require_capability("moodle/user:create", $context);
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/member_create.php", ["id" => $id]);
$list = new moodle_url("/local/kopere_dashboard/plugins/corporate/members.php", ["id" => $id]);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->add_body_class("local-kopere_dashboard");
$PAGE->set_title(get_string("newmember", "koperedashboard_corporate"));
$form = new member_create_form($url, ["id" => $id]);
if ($form->is_cancelled()) {
    redirect($list);
}
if ($data = $form->get_data()) {
    require_sesskey();
    (new member_service())->create($id, $data);
    redirect($list);
}
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/company_edit",
    ["form" => $form->render()]), true);
