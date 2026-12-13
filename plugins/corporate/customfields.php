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
 * Native corporate custom field configuration.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\customfield\company_handler;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$context = context_system::instance();
(new company_access())->require_create();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url("/local/kopere_dashboard/plugins/corporate/customfields.php"));
$PAGE->add_body_class("local-kopere_dashboard");
$PAGE->set_title(get_string("customfields", "koperedashboard_corporate"));
$handler = company_handler::create();
$renderer = $PAGE->get_renderer("core_customfield");
$content = $renderer->render(new \core_customfield\output\management($handler));
layout::page_render($context, $content, true);
