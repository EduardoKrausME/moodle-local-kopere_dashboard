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
 * Student card PDF.
 *
 * @package    koperedashboard_attest
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_attest\helper\studentcard_helper;

require_once(__DIR__ . "/../../../../config.php");

require_login();
require_capability("koperedashboard/attest:view", context_system::instance());
if (!data_submitted()) {
    throw new moodle_exception("invalidaccess", "error");
}
require_sesskey();
$context = context_system::instance();
$PAGE->set_context($context);

$userid = optional_param("userid", $USER->id, PARAM_INT);

$user = studentcard_helper::get_target_user($userid);
studentcard_helper::output_pdf($user);
