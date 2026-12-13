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
 * Company membership list.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\repository\company_repository;
use koperedashboard_corporate\repository\member_repository;
use koperedashboard_corporate\service\invite_service;
use koperedashboard_corporate\service\member_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$context = context_system::instance();
$id = required_param("id", PARAM_INT);
$access = new company_access();
$access->require_permission($id, "manageusers");
$company = (new company_repository())->get($id);
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/members.php", ["id" => $id]);
$service = new member_service();
if ($submitted = data_submitted()) {
    require_sesskey();
    if (!isset($submitted->id) || (int)$submitted->id !== $id) {
        throw new moodle_exception("accessdenied", "koperedashboard_corporate");
    }
    $action = clean_param($submitted->action ?? "", PARAM_ALPHA);
    $userid = clean_param($submitted->userid ?? 0, PARAM_INT);
    if ($action === "associate" || $action === "deactivate") {
        $service->set_active($id, $userid, $action === "associate");
    } else if ($action === "invite") {
        (new invite_service())->send($id, $userid);
    } else if ($action === "reconcile") {
        $service->reconcile($id);
    } else {
        throw new moodle_exception("invalidfield", "koperedashboard_corporate");
    }
    redirect($url);
}
$query = optional_param("q", "", PARAM_TEXT);
$candidatequery = optional_param("candidate", "", PARAM_TEXT);
$status = optional_param("status", -1, PARAM_INT);
$page = max(0, min(100000, optional_param("page", 0, PARAM_INT)));
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->add_body_class("local-kopere_dashboard");
$PAGE->set_title(get_string("members", "koperedashboard_corporate"));
$repo = new member_repository();
$result = $repo->search($id, $query, $status, $page * 25);
$rows = [];
foreach ($result["records"] as $user) {
    $rows[] = [
        "userid" => $user->userid, "name" => fullname($user),
        "active" => (int)$user->status === 1, "suspended" => (bool)$user->suspended,
    ];
}
$candidates = [];
foreach ($repo->candidates($id, $candidatequery) as $user) {
    $candidates[] = ["userid" => $user->id, "name" => fullname($user)];
}
$data = [
    "companyname" => format_string($company->name, true, ["context" => $context]),
    "rows" => $rows, "candidates" => $candidates, "q" => $query, "candidate" => $candidatequery,
    "id" => $id, "sesskey" => sesskey(), "url" => $url,
    "allselected" => $status === -1, "activeselected" => $status === 1, "inactiveselected" => $status === 0,
    "global" => $access->is_global_manager(), "companyactive" => (int)$company->status === 1,
    "cancreate" => $access->is_global_manager() && has_capability("moodle/user:create", $context),
    "createurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/member_create.php", ["id" => $id]),
    "importurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/member_import.php", ["id" => $id]),
    "invitesurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/invites.php", ["id" => $id]),
    "companyurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/company.php", ["id" => $id]),
    "paging" => $OUTPUT->paging_bar($result["total"], $page, 25,
        new moodle_url($url, ["q" => $query, "status" => $status, "candidate" => $candidatequery])),
] + $service->differences($id);
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/members", $data), true);
