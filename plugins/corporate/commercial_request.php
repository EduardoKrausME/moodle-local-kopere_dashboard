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
 * Submit a non-payable licence request.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\commercial\access;
use koperedashboard_corporate\commercial\money;
use koperedashboard_corporate\form\purchase_form;
use koperedashboard_corporate\repository\commercial_repository;
use koperedashboard_corporate\service\commercial_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$id = required_param("id", PARAM_INT);
$catalogid = required_param("catalogid", PARAM_INT);
$access = new access();
$access->require_operation($id, "purchaselicenses");
$course = $access->course($id, $catalogid, true);
$offer = (new commercial_repository())->offer($id, $catalogid, "purchaselicenses");
if (!$offer) {
    throw new moodle_exception("accessdenied", "koperedashboard_corporate");
}
$context = context_system::instance();
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/commercial_request.php", ["id" => $id, "catalogid" => $catalogid]);
$list = new moodle_url("/local/kopere_dashboard/plugins/corporate/commerce.php", ["id" => $id]);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_title(get_string("commercial_request", "koperedashboard_corporate"));
$PAGE->add_body_class("local-kopere_dashboard");
$form = new purchase_form($url, ["id" => $id, "catalogid" => $catalogid,
    "revision" => $offer->revision, "minquantity" => $offer->minquantity]);
if ($form->is_cancelled()) {
    redirect($list);
}
if ($submitted = $form->get_data()) {
    require_sesskey();
    $orderid = (new commercial_service())->request($id, $catalogid, (int)$submitted->quantity,
        (int)$submitted->revision, $submitted->requestkey);
    redirect(new moodle_url("/local/kopere_dashboard/plugins/corporate/commercial_order.php",
        ["id" => $id, "orderid" => $orderid]));
}
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/commercial_form", [
    "title" => get_string("commercial_request", "koperedashboard_corporate"),
    "course" => format_string($course->fullname, true, ["context" => context_course::instance($course->id)]),
    "price" => $offer->currency . " " . money::decimal((int)$offer->unitminor), "min" => $offer->minquantity,
    "max" => $offer->maxquantity, "validdays" => $offer->validdays, "request" => true,
    "listurl" => $list, "form" => $form->render(),
]), true);
