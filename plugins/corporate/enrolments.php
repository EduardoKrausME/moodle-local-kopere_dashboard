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
 * Corporate enrolment preview and confirmation.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\form\enrolment_form;
use koperedashboard_corporate\repository\company_repository;
use koperedashboard_corporate\repository\enrolment_repository;
use koperedashboard_corporate\service\enrolment_consistency;
use koperedashboard_corporate\service\enrolment_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$id = required_param("id", PARAM_INT);
(new company_access())->require_permission($id, "manageenrolments");
$context = context_system::instance();
$company = (new company_repository())->get($id);
$repo = new enrolment_repository();
$options = $repo->courses($id);
$catalogid = optional_param("catalogid", 0, PARAM_INT);
if (!$catalogid && $options) {
    $catalogid = (int)array_key_first($options);
}
$query = optional_param("q", "", PARAM_TEXT);
$page = max(0, min(100000, optional_param("page", 0, PARAM_INT)));
$params = ["id" => $id, "catalogid" => $catalogid, "q" => $query, "page" => $page];
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/enrolments.php", $params);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_title(get_string("corporateenrolments", "koperedashboard_corporate"));
$PAGE->add_body_class("local-kopere_dashboard");
$service = new enrolment_service();
$submitted = data_submitted();
if ($submitted && !empty($submitted->confirmplan)) {
    require_sesskey();
    $preview = $SESSION->corporateenrolpreview ?? null;
    unset($SESSION->corporateenrolpreview);
    $nonce = clean_param($submitted->nonce ?? "", PARAM_ALPHANUM);
    if (!$preview || $preview["userid"] !== (int)$USER->id || $preview["expires"] < time()
            || $preview["plan"]["companyid"] !== $id || $preview["plan"]["catalogid"] !== $catalogid
            || !hash_equals($preview["nonce"], $nonce)) {
        throw new moodle_exception("previewchanged", "koperedashboard_corporate");
    }
    $service->confirm($preview["plan"]);
    redirect($url);
}
$courses = [];
foreach ($options as $key => $label) {
    $courses[] = ["id" => $key, "name" => $label, "selected" => $catalogid === (int)$key];
}
$data = [
    "name" => format_string($company->name, true, ["context" => $context]),
    "id" => $id, "catalogid" => $catalogid, "q" => $query, "courses" => $courses,
    "url" => $url, "sesskey" => sesskey(),
    "searchurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/enrolments.php"),
    "companyurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/company.php", ["id" => $id]),
];
if ($catalogid) {
    $catalog = $repo->catalog($id, $catalogid);
    $classes = [];
    $classnames = [];
    foreach ($repo->classes($id, $catalogid) as $class) {
        $classnames[$class->id] = $class->name;
        if ($class->status) {
            $classes[$class->id] = s($class->name);
        }
    }
    $result = $repo->members($id, $catalogid, $query, $page * 25);
    $members = [];
    $names = [];
    $rows = [];
    $checker = new enrolment_consistency();
    foreach ($result["records"] as $member) {
        $names[$member->id] = fullname($member);
        $state = $member->bindingid ? ($member->bindingstatus ? "active" : "inactive") : "none";
        $status = $state === "none" ? get_string("enrolstatus_none", "koperedashboard_corporate")
            : get_string($state, "koperedashboard_corporate");
        $classname = $classnames[$member->classid] ?? "";
        $members[] = ["userid" => (int)$member->id, "label" => s($names[$member->id] . " — " . $status)];
        $rows[] = ["name" => $names[$member->id], "status" => $status, "class" => $classname,
            "consistency" => get_string("enrolcheck_" . $checker->inspect($id, $catalogid, (int)$member->id),
                "koperedashboard_corporate")];
    }
    $data["rows"] = $rows;
    $data["paging"] = $OUTPUT->paging_bar($result["total"], $page, 25, $url);
    if ($members) {
        $form = new enrolment_form($url, ["members" => $members, "classes" => $classes]);
        if ($values = $form->get_data()) {
            require_sesskey();
            unset($SESSION->corporateenrolpreview);
            $selected = [];
            foreach ($members as $member) {
                $key = "selected_" . $member["userid"];
                if (!empty($values->$key)) {
                    $selected[] = $member["userid"];
                }
            }
            $target = in_array($values->operation, ["enrol", "transfer"], true) ? (int)$values->classid : 0;
            $plan = $service->plan($id, $catalogid, $target, $selected, $values->operation);
            $nonce = bin2hex(random_bytes(24));
            $SESSION->corporateenrolpreview = ["userid" => (int)$USER->id, "expires" => time() + 600,
                "nonce" => $nonce, "plan" => $plan];
            $data["preview"] = true;
            $data["nonce"] = $nonce;
            $data["target"] = $classnames[$target] ?? "";
            foreach ($plan["items"] as $item) {
                $data["items"][] = ["name" => $names[$item["userid"]],
                    "operation" => get_string("enrolplan_" . $item["operation"], "koperedashboard_corporate"),
                    "licenseid" => $item["licenseid"] ?: ""];
            }
        } else {
            $data["form"] = $form->render();
        }
    }
}
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/enrolments", $data), true);
