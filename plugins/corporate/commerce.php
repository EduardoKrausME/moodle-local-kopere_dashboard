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
 * Corporate offers and purchase request history.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\commercial\access;
use koperedashboard_corporate\commercial\kopere_pay_provider;
use koperedashboard_corporate\commercial\money;
use koperedashboard_corporate\commercial\order_state;
use koperedashboard_corporate\repository\commercial_repository;
use koperedashboard_corporate\repository\company_repository;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$id = required_param("id", PARAM_INT);
$kind = optional_param("kind", "", PARAM_ALPHA);
$query = optional_param("q", "", PARAM_TEXT);
$page = max(0, min(100000, optional_param("page", 0, PARAM_INT)));
$status = optional_param("status", -1, PARAM_INT);
$access = new access();
$manage = $access->allowed($id, "manageoffers");
$buy = $access->allowed($id, "purchaselicenses");
$view = $access->allowed($id, "vieworders");
if (!$access->can_open($id)) {
    throw new moodle_exception("accessdenied", "koperedashboard_corporate");
}
if ($kind === "") {
    $kind = $manage || $buy ? "offers" : "orders";
}
if (!in_array($kind, ["offers", "orders"], true) || \core_text::strlen($query) > 100
        || !in_array($status, $kind === "orders" ? range(-1, 7) : [-1, 0, 1], true)) {
    throw new moodle_exception("commercial_invalid", "koperedashboard_corporate");
}
$context = context_system::instance();
$component = "koperedashboard_corporate";
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/commerce.php",
    ["id" => $id, "kind" => $kind, "q" => $query, "status" => $status]);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_title(get_string("corporatecommerce", $component));
$PAGE->add_body_class("local-kopere_dashboard");
$company = (new company_repository())->get($id);
$repo = new commercial_repository();
$result = $repo->page($id, $kind, $query, $status, $page * 25);
$data = [
    "company" => format_string($company->name, true, ["context" => $context]), "id" => $id, "kind" => $kind, "q" => $query,
    "providerstatus" => get_string((new kopere_pay_provider())->status(), $component),
    "statuses" => [], "showoffers" => $manage || $buy, "showorders" => $view || $buy, "orders" => $kind === "orders", "rows" => [],
    "offersurl" => new moodle_url($url, ["kind" => "offers", "q" => "", "status" => -1]),
    "ordersurl" => new moodle_url($url, ["kind" => "orders", "q" => "", "status" => -1]),
    "dashboardurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/dashboard.php", ["companyid" => $id]),
    "searchurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/commerce.php"),
    "paging" => $OUTPUT->paging_bar($result["total"], $page, 25, $url),
];
$states = $kind === "orders" ? order_state::labels() : [0 => "commercial_inactive", 1 => "commercial_active"];
foreach ([-1 => "all"] + $states as $value => $label) {
    $data["statuses"][] = ["value" => $value, "selected" => $status === $value,
        "label" => $value < 0 ? get_string($label) : get_string($label, $component)];
}
foreach ($result["rows"] as $record) {
    $row = ["course" => format_string($record->fullname, true, ["context" => $context])];
    if ($kind === "orders") {
        $row += ["quantity" => $record->quantity, "amount" => $record->currency . " " . money::decimal((int)$record->totalminor),
            "state" => get_string(order_state::labels()[(int)$record->status] ?? "commercial_review", $component),
            "detailurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/commercial_order.php",
                ["id" => $id, "orderid" => $record->id])];
    } else {
        $row += ["amount" => $record->id ? $record->currency . " " . money::decimal((int)$record->unitminor) : "",
            "state" => get_string($record->id && $record->status ? "commercial_active" : "commercial_inactive", $component),
            "canedit" => $manage, "canrequest" => $buy && $record->id && $record->status,
            "editurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/commercial_offer.php",
                ["id" => $id, "catalogid" => $record->catalogid]),
            "requesturl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/commercial_request.php",
                ["id" => $id, "catalogid" => $record->catalogid])];
    }
    $data["rows"][] = $row;
}
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/commerce", $data), true);
