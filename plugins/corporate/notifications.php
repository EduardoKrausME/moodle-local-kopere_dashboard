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
 * Company notification settings and personal delivery history.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\form\notification_form;
use koperedashboard_corporate\notification\recipient_access;
use koperedashboard_corporate\notification\rules;
use koperedashboard_corporate\repository\company_repository;
use koperedashboard_corporate\repository\notification_repository;
use koperedashboard_corporate\service\notification_configuration;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$id = required_param("id", PARAM_INT);
$key = optional_param("rulekey", "", PARAM_ALPHA);
$page = max(0, min(100000, optional_param("page", 0, PARAM_INT)));
$access = new company_access();
$access->require_permission($id, "managenotifications");
$company = (new company_repository())->get($id);
$context = context_system::instance();
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/notifications.php", ["id" => $id]);
$PAGE->set_context($context);
$PAGE->set_url($url, ["rulekey" => $key, "page" => $page]);
$PAGE->set_title(get_string("corporatenotifications", "koperedashboard_corporate"));
$PAGE->add_body_class("local-kopere_dashboard");
$component = "koperedashboard_corporate";
$configuration = new notification_configuration();
$data = ["company" => format_string($company->name, true, ["context" => $context]), "rules" => [],
    "listurl" => $url, "dashboardurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/dashboard.php",
        ["companyid" => $id]),
    "preferencesurl" => new moodle_url("/message/notificationpreferences.php")];
if ($key !== "") {
    $rule = $configuration->get($id, $key);
    $editurl = new moodle_url($url, ["rulekey" => $key]);
    $form = new notification_form($editurl, ["id" => $id, "rulekey" => $key, "timemodified" => $rule->timemodified]);
    $form->set_data($rule);
    if ($form->is_cancelled()) {
        redirect($url);
    }
    if ($submitted = $form->get_data()) {
        require_sesskey();
        $configuration->save($id, $key, $submitted);
        redirect($url);
    }
    $data["editing"] = true;
    $data["rulename"] = get_string("notification_rule_" . $key, $component);
    $data["form"] = $form->render();
} else {
    foreach (rules::DEFINITIONS as $rulekey => $definition) {
        if (!$access->can_manage($id, $definition[0])) {
            continue;
        }
        $rule = $configuration->get($id, $rulekey);
        $state = !$rule->enabled ? "disabled" : ((new recipient_access())->owner($rule) ? "enabled" : "paused");
        $data["rules"][] = [
            "name" => get_string("notification_rule_" . $rulekey, $component),
            "state" => get_string("notification_state_" . $state, $component),
            "audience" => get_string("notification_audience_" . $rule->audience, $component),
            "threshold" => $rule->threshold, "interval" => $rule->intervaldays,
            "url" => new moodle_url($url, ["rulekey" => $rulekey]),
        ];
    }
    $history = (new notification_repository())->history($id, $page * 25);
    $data["history"] = [];
    foreach ($history["records"] as $record) {
        $data["history"][] = ["rule" => get_string("notification_rule_" . $record->rulekey, $component),
            "status" => get_string("notification_status_" . $record->status, $component),
            "date" => userdate($record->timecreated)];
    }
    $data["paging"] = $OUTPUT->paging_bar($history["total"], $page, 25, $url);
}
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/notifications", $data), true);
