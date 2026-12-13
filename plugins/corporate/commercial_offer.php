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
 * Manage a scoped licence offer.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\commercial\access;
use koperedashboard_corporate\commercial\money;
use koperedashboard_corporate\form\offer_form;
use koperedashboard_corporate\repository\commercial_repository;
use koperedashboard_corporate\service\commercial_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$id = required_param("id", PARAM_INT);
$catalogid = required_param("catalogid", PARAM_INT);
$access = new access();
$access->require_operation($id, "manageoffers");
$course = $access->course($id, $catalogid);
$offer = (new commercial_repository())->offer($id, $catalogid, "manageoffers");
$context = context_system::instance();
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/commercial_offer.php", ["id" => $id, "catalogid" => $catalogid]);
$list = new moodle_url("/local/kopere_dashboard/plugins/corporate/commerce.php", ["id" => $id]);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_title(get_string("commercial_edit", "koperedashboard_corporate"));
$PAGE->add_body_class("local-kopere_dashboard");
$revision = (int)($offer->revision ?? 0);
$form = new offer_form($url, ["id" => $id, "catalogid" => $catalogid, "revision" => $revision]);
$data = $offer ? clone $offer : (object)["currency" => "BRL", "minquantity" => 1, "maxquantity" => 100,
    "validdays" => 365, "reusable" => 1, "status" => 0];
$data->id = $id;
$data->catalogid = $catalogid;
$data->revision = $revision;
if ($offer) {
    $data->price = money::decimal((int)$offer->unitminor);
}
$form->set_data($data);
if ($form->is_cancelled()) {
    redirect($list);
}
if ($submitted = $form->get_data()) {
    require_sesskey();
    (new commercial_service())->save_offer($id, $catalogid, $submitted, (int)$submitted->revision);
    redirect($list);
}
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/commercial_form", [
    "title" => get_string("commercial_edit", "koperedashboard_corporate"),
    "course" => format_string($course->fullname, true, ["context" => context_course::instance($course->id)]),
    "listurl" => $list, "form" => $form->render(),
]), true);
