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
 * Edit a company licence lot.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\form\license_form;
use koperedashboard_corporate\repository\license_repository;
use koperedashboard_corporate\service\license_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$id = required_param("id", PARAM_INT);
$catalogid = required_param("catalogid", PARAM_INT);
$licenseid = optional_param("licenseid", 0, PARAM_INT);
$context = context_system::instance();
$service = new license_service();
$service->require_admin($id);
$repository = new license_repository();
$catalog = $repository->catalog($id, $catalogid);
if (!$catalog->companystatus || (!$licenseid && !$catalog->catalogstatus)) {
    throw new moodle_exception("accessdenied", "koperedashboard_corporate");
}
$lot = $licenseid ? $repository->get($id, $licenseid) : (object)[
    "catalogid" => $catalogid, "quantity" => 1, "status" => 1, "revision" => 0,
    "unlimited" => 0, "reusable" => 0, "validfrom" => 0, "validuntil" => 0,
];
if ((int)$lot->catalogid !== $catalogid) {
    throw new moodle_exception("accessdenied", "koperedashboard_corporate");
}
$params = ["id" => $id, "catalogid" => $catalogid, "licenseid" => $licenseid];
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/license_edit.php", $params);
$list = new moodle_url("/local/kopere_dashboard/plugins/corporate/licenses.php", ["id" => $id, "catalogid" => $catalogid]);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->add_body_class("local-kopere_dashboard");
$PAGE->set_title(get_string("licenseedit", "koperedashboard_corporate"));
$form = new license_form($url);
$defaults = clone $lot;
$defaults->id = $id;
$defaults->licenseid = $licenseid;
$defaults->requestkey = bin2hex(random_bytes(32));
$form->set_data($defaults);
if ($form->is_cancelled()) {
    redirect($list);
}
if ($data = $form->get_data()) {
    require_sesskey();
    if ((int)$data->id !== $id || (int)$data->catalogid !== $catalogid || (int)$data->licenseid !== $licenseid) {
        throw new moodle_exception("accessdenied", "koperedashboard_corporate");
    }
    if (!empty($data->unlimited)) {
        $data->quantity = 0;
    }
    $service->save($id, $catalogid, $licenseid, $data, $data->requestkey, (int)$data->revision);
    redirect($list);
}
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/license_edit", [
    "form" => $form->render(), "listurl" => $list,
    "course" => format_string($catalog->fullname, true, ["context" => context_course::instance($catalog->id)]),
]), true);
