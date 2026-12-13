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
 * Corporate report centre.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\report\registry;
use koperedashboard_corporate\repository\company_repository;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$id = required_param("id", PARAM_INT);
$company = (new company_repository())->get($id);
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url("/local/kopere_dashboard/plugins/corporate/reports.php", ["id" => $id]));
$PAGE->set_title(get_string("corporatereports", "koperedashboard_corporate"));
$PAGE->add_body_class("local-kopere_dashboard");
$data = ["company" => format_string($company->name, true, ["context" => $context]), "reports" => [],
    "dashboardurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/dashboard.php", ["companyid" => $id])];
foreach ((new registry())->options($id) as $type => $label) {
    $data["reports"][] = ["name" => $label, "url" => new moodle_url("/local/kopere_dashboard/plugins/corporate/report.php",
        ["id" => $id, "type" => $type])];
}
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/reports", $data), true);
