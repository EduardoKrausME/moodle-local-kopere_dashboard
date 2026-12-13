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
 * Corporate scheduled notification processing.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$tasks = [
    [
        "classname" => "\\koperedashboard_corporate\\task\\process_notifications",
        "blocking" => 0,
        "minute" => "*/10",
        "hour" => "*",
        "day" => "*",
        "month" => "*",
        "dayofweek" => "*",
    ],
    [
        "classname" => "\\koperedashboard_corporate\\task\\cleanup_notifications",
        "blocking" => 0,
        "minute" => "R",
        "hour" => "3",
        "day" => "*",
        "month" => "*",
        "dayofweek" => "*",
    ],
    [
        "classname" => "\\koperedashboard_corporate\\task\\reconcile_commercial",
        "blocking" => 0,
        "minute" => "*/10",
        "hour" => "*",
        "day" => "*",
        "month" => "*",
        "dayofweek" => "*",
    ],
    [
        "classname" => "\\koperedashboard_corporate\\task\\reconcile_enrolments",
        "blocking" => 0,
        "minute" => "*/5",
        "hour" => "*",
        "day" => "*",
        "month" => "*",
        "dayofweek" => "*",
    ],
];
