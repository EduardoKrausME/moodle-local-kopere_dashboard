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
 * Scoped manager list and search.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\repository\company_repository;
use koperedashboard_corporate\repository\grant_repository;
use koperedashboard_corporate\service\manager_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$context = context_system::instance();
$id = required_param("id", PARAM_INT);
$access = new company_access();
$access->require_permission($id, "managemanagers");
$company = (new company_repository())->get($id);
$query = optional_param("q", "", PARAM_TEXT);
$page = max(0, min(100000, optional_param("page", 0, PARAM_INT)));
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/managers.php", ["id" => $id, "q" => $query]);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->add_body_class("local-kopere_dashboard");
$PAGE->set_title(get_string("managers", "koperedashboard_corporate"));
$repository = new grant_repository();
$service = new manager_service();
$results = $repository->managers($id, $page * 25, 25);
$rows = [];
foreach ($results["records"] as $user) {
    $permissions = $repository->active_permissions($id, (int)$user->id);
    $labels = [];
    foreach ($permissions as $permission) {
        if (isset(company_access::operation_capabilities()[$permission])) {
            $labels[] = get_string("permission_" . $permission, "koperedashboard_corporate");
        }
    }
    $rows[] = [
        "name" => fullname($user),
        "permissions" => implode(", ", $labels),
        "active" => in_array("view", $permissions, true) && !$user->suspended
            && has_capability(company_access::VIEW, $context, $user->id),
        "canedit" => $service->can_edit_target($id, (int)$user->id),
        "editurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/manager_edit.php",
            ["id" => $id, "userid" => $user->id]),
    ];
}
$candidates = [];
foreach ($repository->candidates($id, $query) as $user) {
    $candidates[] = [
        "name" => fullname($user),
        "editurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/manager_edit.php",
            ["id" => $id, "userid" => $user->id]),
    ];
}
$content = $OUTPUT->render_from_template("koperedashboard_corporate/managers", [
    "companyname" => format_string($company->name, true, ["context" => $context]),
    "rows" => $rows, "candidates" => $candidates,
    "searched" => \core_text::strlen(trim($query)) >= 3,
    "q" => $query, "id" => $id,
    "searchurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/managers.php"),
    "companyurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/company.php", ["id" => $id]),
    "paging" => $OUTPUT->paging_bar($results["total"], $page, 25, $url),
]);
layout::page_render($context, $content, true);
