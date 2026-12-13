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
 * Authorized company editing.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\customfield\company_handler;
use koperedashboard_corporate\form\company_form;
use koperedashboard_corporate\repository\company_repository;
use koperedashboard_corporate\service\company_logo;
use koperedashboard_corporate\service\company_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$context = context_system::instance();
$id = optional_param("id", 0, PARAM_INT);
$access = new company_access();
if ($id) {
    $access->require_permission($id, "managecompanies");
    $company = (new company_repository())->get($id);
} else {
    $access->require_create();
    $company = (object)["id" => 0];
}
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/company_edit.php", ["id" => $id]);
$list = new moodle_url("/local/kopere_dashboard/plugins/corporate/companies.php");
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->add_body_class("local-kopere_dashboard");
$PAGE->set_title(get_string($id ? "editcompany" : "newcompany", "koperedashboard_corporate"));
$draftid = file_get_submitted_draft_itemid("logo");
file_prepare_draft_area($draftid, $context->id, "koperedashboard_corporate", "logo", $id, company_logo::options());
$company->logo = $draftid;
company_handler::create()->instance_form_before_set_data($company);
$form = new company_form($url, ["id" => $id]);
$form->set_data($company);
if ($form->is_cancelled()) {
    redirect($list);
}
if ($data = $form->get_data()) {
    require_sesskey();
    $savedid = (new company_service())->save($data, $id);
    redirect(new moodle_url("/local/kopere_dashboard/plugins/corporate/company.php", ["id" => $savedid]));
}
$content = $OUTPUT->render_from_template("koperedashboard_corporate/company_edit", ["form" => $form->render()]);
layout::page_render($context, $content, true);
