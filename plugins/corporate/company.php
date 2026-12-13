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
 * Authorized company details.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\customfield\company_handler;
use koperedashboard_corporate\repository\company_repository;
use koperedashboard_corporate\service\company_logo;
use koperedashboard_corporate\service\company_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$context = context_system::instance();
$id = required_param("id", PARAM_INT);
$access = new company_access();
$access->require_access($id);
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/company.php", ["id" => $id]);
if ($submitted = data_submitted()) {
    require_sesskey();
    if (!isset($submitted->id, $submitted->active) || (int)$submitted->id !== $id) {
        throw new moodle_exception("invalidfield", "koperedashboard_corporate");
    }
    $active = clean_param($submitted->active, PARAM_INT);
    if (!in_array($active, [0, 1], true)) {
        throw new moodle_exception("invalidfield", "koperedashboard_corporate");
    }
    (new company_service())->set_active($id, (bool)$active);
    redirect($url);
}
$company = (new company_repository())->get($id);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->add_body_class("local-kopere_dashboard");
$PAGE->set_title(get_string("company", "koperedashboard_corporate"));
$fields = [];
foreach (["idnumber", "taxid", "country", "email", "phone", "address", "city", "postcode"] as $field) {
    $fields[] = ["label" => get_string($field, "koperedashboard_corporate"), "value" => (string)$company->$field];
}
$custom = [];
foreach (company_handler::create()->get_instance_data($id) as $field) {
    $custom[] = ["label" => $field->get_field()->get_formatted_name(), "value" => strip_tags((string)$field->export_value())];
}
// Global company administrators may see the latest company audit entries.
$history = [];
if ($access->can_create()) {
    $actions = [
        "company_created" => get_string("eventcompanycreated", "koperedashboard_corporate"),
        "company_updated" => get_string("eventcompanyupdated", "koperedashboard_corporate"),
        "company_activated" => get_string("eventcompanyactivated", "koperedashboard_corporate"),
        "company_deactivated" => get_string("eventcompanydeactivated", "koperedashboard_corporate"),
    ];
    $logs = $DB->get_records("local_kopere_dashboard_audit", [
        "component" => "koperedashboard_corporate",
        "objecttable" => "koperedashboard_corp_company",
        "objectid" => $id,
    ], "timecreated DESC, id DESC", "id, action, timecreated", 0, 50);
    foreach ($logs as $log) {
        if (isset($actions[$log->action])) {
            $history[] = ["action" => $actions[$log->action], "date" => userdate($log->timecreated)];
        }
    }
}
$content = $OUTPUT->render_from_template("koperedashboard_corporate/company", [
    "id" => $id,
    "history" => $history,
    "showhistory" => $access->can_create(),
    "name" => format_string($company->name, true, ["context" => $context]),
    "fields" => $fields,
    "customfields" => $custom,
    "logo" => company_logo::url($id),
    "active" => (int)$company->status === 1,
    "nextstatus" => (int)$company->status === 1 ? 0 : 1,
    "canmanagemanagers" => $access->can_manage($id, "managemanagers"),
    "managersurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/managers.php", ["id" => $id]),
    "canmanageusers" => $access->can_manage($id, "manageusers"),
    "membersurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/members.php", ["id" => $id]),
    "canmanagecatalog" => $access->can_manage($id, "managecatalog"),
    "catalogurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/catalog.php", ["id" => $id]),
    "canmanagelicenses" => $access->can_manage($id, "managelicenses"),
    "licensesurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/licenses.php", ["id" => $id]),
    "canmanageclasses" => $access->can_manage($id, "manageclasses"),
    "classesurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/classes.php", ["id" => $id]),
    "canmanageenrolments" => $access->can_manage($id, "manageenrolments"),
    "enrolmentsurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/enrolments.php", ["id" => $id]),
    "canviewprogress" => $access->can_manage($id, "viewprogress"),
    "progressurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/progress.php", ["id" => $id]),
    "canviewcertificates" => $access->can_manage($id, "viewcertificates"),
    "certificatesurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/certificates.php", ["id" => $id]),
    "canviewreports" => (bool)(new \koperedashboard_corporate\report\registry())->options($id),
    "reportsurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/reports.php", ["id" => $id]),
    "canmanagenotifications" => $access->can_manage($id, "managenotifications"),
    "notificationsurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/notifications.php", ["id" => $id]),
    "dashboardurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/dashboard.php", ["companyid" => $id]),
    "canedit" => $access->can_manage($id, "managecompanies"),
    "canstatus" => $access->can_create(),
    "sesskey" => sesskey(),
    "url" => $url,
    "editurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/company_edit.php", ["id" => $id]),
    "listurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/companies.php"),
]);
layout::page_render($context, $content, true);
