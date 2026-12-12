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
 * Corporate landing page.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\access\company_access;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$access = new company_access();
if (!$access->can_view()) {
    throw new moodle_exception("accessdenied", "koperedashboard_corporate");
}
$id = optional_param("companyid", 0, PARAM_INT);
if ($id) {
    $access->require_access($id);
    redirect(new moodle_url("/local/kopere_dashboard/plugins/corporate/company.php", ["id" => $id]));
}
redirect(new moodle_url("/local/kopere_dashboard/plugins/corporate/companies.php"));
