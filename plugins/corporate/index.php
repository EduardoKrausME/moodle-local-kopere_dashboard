<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Protected corporate landing page.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");

require_login();
$context = context_system::instance();
require_capability(company_access::VIEW, $context);
$access = new company_access();
if (!$access->can_view()) {
    throw new moodle_exception("accessdenied", "koperedashboard_corporate");
}
$companyid = optional_param("companyid", 0, PARAM_INT);
if ($companyid !== 0) {
    $access->require_access($companyid);
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url("/local/kopere_dashboard/plugins/corporate/"));
$PAGE->add_body_class("local-kopere_dashboard");
$PAGE->set_title(get_string("pluginname", "koperedashboard_corporate"));

$content = $OUTPUT->render_from_template("koperedashboard_corporate/index", [
    "hascompanies" => !empty($access->get_allowed_company_ids()),
]);
layout::page_render($context, $content, true);
