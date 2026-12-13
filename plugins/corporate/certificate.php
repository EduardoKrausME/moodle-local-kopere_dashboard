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
 * Authorized individual certificate and original document.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\output\certificate_presentation;
use koperedashboard_corporate\service\certificate_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_once($CFG->libdir . "/filelib.php");
require_login();
$id = required_param("id", PARAM_INT);
$catalogid = required_param("catalogid", PARAM_INT);
$issueid = required_param("issueid", PARAM_INT);
$action = optional_param("action", "", PARAM_ALPHA);
$service = new certificate_service();
if (in_array($action, ["view", "download"], true)) {
    $file = $service->file($id, $catalogid, $issueid);
    // Never reveal the issuer verification code in the suggested filename.
    \core\session\manager::write_close();
    $disposition = $action === "download" ? "attachment" : "inline";
    header("Content-Type: application/pdf");
    header("Content-Disposition: " . $disposition . "; filename=\"certificate-" . $issueid . ".pdf\"");
    header("Cache-Control: private, no-store, max-age=0");
    header("Pragma: no-cache");
    header("Expires: 0");
    header("X-Content-Type-Options: nosniff");
    $file->readfile();
    exit;
}
if ($action !== "") {
    throw new moodle_exception("accessdenied", "koperedashboard_corporate");
}
$data = (new certificate_presentation())->row($id, $service->detail($id, $catalogid, $issueid));
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url($data["url"]);
$PAGE->set_title(get_string("corporatecertificates", "koperedashboard_corporate"));
$PAGE->add_body_class("local-kopere_dashboard");
$data["listurl"] = new moodle_url("/local/kopere_dashboard/plugins/corporate/certificates.php",
    ["id" => $id, "catalogid" => $catalogid]);
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/certificate", $data), true);
