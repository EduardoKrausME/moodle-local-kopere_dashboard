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
 * Authorized local request detail and cancellation.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\commercial\access;
use koperedashboard_corporate\commercial\money;
use koperedashboard_corporate\repository\commercial_repository;
use koperedashboard_corporate\service\payment_service;
use koperedashboard_corporate\commercial\kopere_pay_provider;
use koperedashboard_corporate\commercial\order_state;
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
$action = optional_param("action", "", PARAM_ALPHA);
if (optional_param("cancel", 0, PARAM_BOOL)) {
    $action = "cancel";
}
if ($action !== "") {
    if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST" || !data_submitted()) {
        throw new moodle_exception("accessdenied", "koperedashboard_corporate");
    }
    require_sesskey();
    $service = new payment_service();
    if ($action === "checkout") {
        $invoice = $service->checkout($id, $orderid);
        if ($invoice) {
            redirect($invoice);
        }
    } else if ($action === "cancel") {
        $service->cancel($id, $orderid);
    } else if ($action === "refund") {
        if (!optional_param("confirmrefund", 0, PARAM_BOOL)) {
            throw new moodle_exception("commercial_refundconfirm", "koperedashboard_corporate");
        }
        $service->refund($id, $orderid);
    } else if ($action === "reconcile") {
        // Viewing a scoped order does not authorize any arbitrary payment or licence.
        $repo->order($id, $orderid, $view ? "vieworders" : "purchaselicenses");
        if ((int)$order->lastcheck < time() - 30) {
            $service->reconcile($orderid);
        }
    } else {
        throw new moodle_exception("accessdenied", "koperedashboard_corporate");
    }
    redirect($url);
}
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_title(get_string("commercial_order", "koperedashboard_corporate"));
$PAGE->add_body_class("local-kopere_dashboard");
$state = order_state::labels()[(int)$order->status] ?? "commercial_review";
$provider = new kopere_pay_provider();
$buyer = (int)$order->userid === (int)$USER->id && $access->allowed($id, "purchaselicenses");
$canpay = $buyer && $provider->checkout_allowed() && (bool)$course->linkstatus && (bool)$course->companystatus;
$data = ["id" => $id, "orderid" => $orderid, "sesskey" => sesskey(),
    "course" => format_string($course->fullname, true, ["context" => context_course::instance($course->id)]),
    "state" => get_string($state, "koperedashboard_corporate"), "quantity" => $order->quantity,
    "price" => $order->currency . " " . money::decimal((int)$order->unitminor),
    "total" => $order->currency . " " . money::decimal((int)$order->totalminor), "validdays" => $order->validdays,
    "reusable" => get_string($order->reusable ? "yes" : "no"), "date" => userdate($order->timecreated),
    "cancancel" => $buyer && ((int)$order->status === order_state::DRAFT
        || ((int)$order->status === order_state::PENDING && $provider->compatible()
            && has_capability("local/kopere_pay:checkoutcommercial", $context))),
    "cancheckout" => $canpay && in_array((int)$order->status, [order_state::DRAFT, order_state::PENDING], true),
    "canreconcile" => $provider->compatible() && ((int)$order->status >= order_state::PENDING
        || ((int)$order->status === order_state::CANCELLED && $order->lastcheck)),
    "canrefund" => $provider->compatible() && $view && $access->allowed($id, "manageoffers")
        && has_capability("local/kopere_pay:refundcommercial", $context)
        && in_array((int)$order->status, [order_state::GRANTED, order_state::WAITING_GRANT, order_state::TESTPAID], true),
    "providerstatus" => get_string($provider->status(), "koperedashboard_corporate"),
    "actionurl" => $url,
    "listurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/commerce.php",
        ["id" => $id, "kind" => "orders"]),
];
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/commercial_order", $data), true);
