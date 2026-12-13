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
 * index.php.
 *
 * @package    koperedashboard_attest
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.RequireLogin.Missing
use koperedashboard_attest\validation;

require_once(__DIR__ . "/../../../../../config.php");

$token = required_param("token", PARAM_RAW);
if (!preg_match("/\A[A-Za-z0-9_-]{1,256}\z/", $token)) {
    throw new moodle_exception("invalidaccess", "error");
}
$PAGE->set_url(new moodle_url("/local/kopere_dashboard/plugins/attest/v/"));
$PAGE->set_context(context_system::instance());
$PAGE->set_cacheable(false);
header("Referrer-Policy: no-referrer");
header("X-Robots-Tag: noindex, nofollow");

if (!validation::validate($token)) {
    throw new moodle_exception("invalidaccess", "error");
}
