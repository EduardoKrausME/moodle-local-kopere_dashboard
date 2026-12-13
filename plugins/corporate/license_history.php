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
 * View immutable licence history.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\output\license_presentation;
use koperedashboard_corporate\repository\license_repository;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$id = required_param("id", PARAM_INT);
$licenseid = required_param("licenseid", PARAM_INT);
$page = max(0, min(100000, optional_param("page", 0, PARAM_INT)));
$context = context_system::instance();
$repository = new license_repository();
$lot = $repository->get($id, $licenseid);
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/license_history.php",
    ["id" => $id, "licenseid" => $licenseid]);
$PAGE->set_context($context);
$PAGE->set_url($url, ["page" => $page]);
$PAGE->add_body_class("local-kopere_dashboard");
$PAGE->set_title(get_string("licensehistory", "koperedashboard_corporate"));
$result = $repository->history($id, $licenseid, $page * 25);
$rows = [];
foreach ($result["records"] as $entry) {
    $before = json_decode($entry->beforedata, false, 512, JSON_THROW_ON_ERROR);
    $after = json_decode($entry->afterdata, false, 512, JSON_THROW_ON_ERROR);
    $rows[] = [
        "action" => get_string("licenseaction_" . $entry->action, "koperedashboard_corporate"),
        "date" => userdate($entry->timecreated),
        "before" => $before ? license_presentation::terms($before) : null,
        "after" => license_presentation::terms($after),
        "allocationmovement" => property_exists($after, "allocationstatus"),
        "allocationstatus" => property_exists($after, "allocationstatus")
            ? get_string("allocationstatus_" . $after->allocationstatus, "koperedashboard_corporate") : "",
    ];
}
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/license_history", [
    "lotid" => $licenseid, "rows" => $rows,
    "listurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/licenses.php",
        ["id" => $id, "catalogid" => $lot->catalogid]),
    "paging" => $OUTPUT->paging_bar($result["total"], $page, 25, $url),
]), true);
