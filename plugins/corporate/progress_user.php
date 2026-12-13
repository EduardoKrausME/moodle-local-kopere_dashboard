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
 * Individual academic progress.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\output\progress_presentation;
use koperedashboard_corporate\repository\progress_repository;
use koperedashboard_corporate\service\progress_service;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$id = required_param("id", PARAM_INT);
$catalogid = required_param("catalogid", PARAM_INT);
$userid = required_param("userid", PARAM_INT);
$row = (new progress_service())->individual($id, $catalogid, $userid);
$course = (new progress_repository())->course($id, $catalogid);
$context = context_system::instance();
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/progress_user.php",
    ["id" => $id, "catalogid" => $catalogid, "userid" => $userid]);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_title(get_string("academicprogress", "koperedashboard_corporate"));
$PAGE->add_body_class("local-kopere_dashboard");
$data = (new progress_presentation())->row($row, $id, $catalogid);
$data["course"] = format_string($course->fullname, true, ["context" => context_course::instance($course->id)]);
$data["listurl"] = new moodle_url("/local/kopere_dashboard/plugins/corporate/progress.php",
    ["id" => $id, "catalogid" => $catalogid]);
layout::page_render($context, $OUTPUT->render_from_template("koperedashboard_corporate/progress_user", $data), true);
