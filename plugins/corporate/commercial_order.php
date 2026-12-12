<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Authorized local request detail and cancellation.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\commercial\access;
use koperedashboard_corporate\commercial\money;
use koperedashboard_corporate\repository\commercial_repository;
use koperedashboard_corporate\service\commercial_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$id = required_param("id", PARAM_INT);
$orderid = required_param("orderid", PARAM_INT);
$access = new access();
$repo = new commercial_repository();
$view = $access->allowed($id, "vieworders");
$order = $repo->order($id, $orderid, $view ? "vieworders" : "purchaselicenses");
$course = $access->course($id, (int)$order->catalogid);
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/commercial_order.php", ["id" => $id, "orderid" => $orderid]);
if (optional_param("cancel", 0, PARAM_BOOL)) {
    if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST" || !data_submitted()) {
        throw new moodle_exception("accessdenied", "koperedashboard_corporate");
    }
    require_sesskey();
    (new commercial_service())->cancel($id, $orderid);
    redirect($url);
}
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_title(get_string("commercial_order", "koperedashboard_corporate"));
$PAGE->add_body_class("local-kopere_dashboard");
$state = (int)$order->status === commercial_service::BLOCKED ? "commercial_blocked" : "commercial_cancelled";
$data = ["id" => $id, "orderid" => $orderid, "sesskey" => sesskey(),
    "course" => format_string($course->fullname, true, ["context" => context_course::instance($course->id)]),
    "state" => get_string($state, "koperedashboard_corporate"), "quantity" => $order->quantity,
    "price" => $order->currency . " " . money::decimal((int)$order->unitminor),
    "total" => $order->currency . " " . money::decimal((int)$order->totalminor), "validdays" => $order->validdays,
    "reusable" => get_string($order->reusable ? "yes" : "no"), "date" => userdate($order->timecreated),
    "cancancel" => (int)$order->status === commercial_service::BLOCKED && (int)$order->userid === (int)$USER->id
        && $access->allowed($id, "purchaselicenses"),
    "actionurl" => $url,
    "listurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/commerce.php",
        ["id" => $id, "kind" => "orders"]),
];
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/commercial_order", $data), true);
