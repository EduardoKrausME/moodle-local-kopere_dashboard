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
 * CSV preview and explicit confirmation.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\form\member_import_form;
use koperedashboard_corporate\service\import_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$context = context_system::instance();
$id = required_param("id", PARAM_INT);
$service = new import_service();
$service->require_import($id);
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/member_import.php", ["id" => $id]);
$list = new moodle_url("/local/kopere_dashboard/plugins/corporate/members.php", ["id" => $id]);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->add_body_class("local-kopere_dashboard");
$PAGE->set_title(get_string("importmembers", "koperedashboard_corporate"));
$submitted = data_submitted();
if ($submitted && !empty($submitted->confirmimport)) {
    require_sesskey();
    $nonce = clean_param($submitted->nonce ?? "", PARAM_ALPHANUM);
    $preview = $SESSION->corporateimport ?? null;
    unset($SESSION->corporateimport);
    if (!$preview || $preview["companyid"] !== $id || $preview["userid"] !== (int)$USER->id
            || $preview["expires"] < time() || !hash_equals($preview["nonce"], $nonce)) {
        throw new moodle_exception("previewchanged", "koperedashboard_corporate");
    }
    $service->execute($id, $preview["plan"]);
    redirect($list);
}
$form = new member_import_form($url, ["id" => $id]);
if ($form->is_cancelled()) {
    unset($SESSION->corporateimport);
    redirect($list);
}
$data = ["form" => $form->render(), "url" => $url, "id" => $id, "sesskey" => sesskey()];
if ($form->get_data()) {
    require_sesskey();
    unset($SESSION->corporateimport);
    $plan = $service->plan($id, $service->parse($id, $form->get_file_content("csv")));
    $nonce = bin2hex(random_bytes(16));
    $SESSION->corporateimport = [
        "companyid" => $id, "userid" => (int)$USER->id, "expires" => time() + 600, "nonce" => $nonce, "plan" => $plan,
    ];
    $rows = [];
    foreach ($plan as $item) {
        $rows[] = ["username" => $item["row"]["username"], "email" => $item["row"]["email"],
            "action" => get_string("csv_" . $item["action"], "koperedashboard_corporate")];
    }
    $data["rows"] = $rows;
    $data["nonce"] = $nonce;
    $data["canconfirm"] = !in_array("error", array_column($plan, "action"), true);
}
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/member_import", $data), true);
