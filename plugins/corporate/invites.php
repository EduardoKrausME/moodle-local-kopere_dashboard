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
 * List and revoke scoped invitations.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\service\invite_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$context = context_system::instance();
$id = required_param("id", PARAM_INT);
(new company_access())->require_permission($id, "manageusers");
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/invites.php", ["id" => $id]);
if ($submitted = data_submitted()) {
    require_sesskey();
    if ((int)($submitted->id ?? 0) !== $id) {
        throw new moodle_exception("accessdenied", "koperedashboard_corporate");
    }
    (new invite_service())->revoke($id, clean_param($submitted->inviteid ?? 0, PARAM_INT));
    redirect($url);
}
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->add_body_class("local-kopere_dashboard");
$PAGE->set_title(get_string("invites", "koperedashboard_corporate"));
$page = max(0, min(100000, optional_param("page", 0, PARAM_INT)));
$records = $DB->get_records_sql("SELECT i.id, i.userid, i.status, i.timeexpires, u.firstname, u.lastname
    FROM {koperedashboard_corp_invite} i JOIN {user} u ON u.id = i.userid
    WHERE i.companyid = :companyid AND u.deleted = 0 ORDER BY i.id DESC", ["companyid" => $id], $page * 25, 25);
$rows = [];
foreach ($records as $record) {
    $status = (int)$record->status === 0 && $record->timeexpires <= time() ? 3 : (int)$record->status;
    $rows[] = [
        "inviteid" => $record->id, "name" => fullname($record), "expires" => userdate($record->timeexpires),
        "status" => get_string("invitestatus" . $status, "koperedashboard_corporate"), "pending" => $status === 0,
    ];
}
$total = $DB->count_records_sql("SELECT COUNT(1) FROM {koperedashboard_corp_invite} i
    JOIN {user} u ON u.id = i.userid WHERE i.companyid = :companyid AND u.deleted = 0", ["companyid" => $id]);
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/invites", [
    "rows" => $rows, "id" => $id, "url" => $url, "sesskey" => sesskey(),
    "listurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/members.php", ["id" => $id]),
    "paging" => $OUTPUT->paging_bar($total, $page, 25, $url),
]), true);
