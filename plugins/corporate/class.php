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
 * View company class details and group consistency.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\repository\class_repository;
use koperedashboard_corporate\service\class_group;
use local_kopere_dashboard\output\layout;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$id = required_param("id", PARAM_INT);
$classid = required_param("classid", PARAM_INT);
$repository = new class_repository();
$record = $repository->get($id, $classid);
$catalog = $repository->catalog($id, (int)$record->catalogid);
$context = context_system::instance();
$coursecontext = context_course::instance($catalog->id);
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/class.php", ["id" => $id, "classid" => $classid]);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_title(get_string("classes", "koperedashboard_corporate"));
$PAGE->add_body_class("local-kopere_dashboard");
$consistency = (new class_group())->consistency($record, (int)$catalog->id);
$content = $OUTPUT->render_from_template("koperedashboard_corporate/class", [
    "name" => $record->name, "code" => $record->idnumber, "description" => $record->description,
    "course" => format_string($catalog->fullname, true, ["context" => $coursecontext]),
    "capacity" => $record->capacity, "active" => (bool)$record->status,
    "start" => $record->timestart ? userdate($record->timestart) : get_string("licensenolimit", "koperedashboard_corporate"),
    "end" => $record->timeend ? userdate($record->timeend) : get_string("licensenolimit", "koperedashboard_corporate"),
    "consistency" => get_string("classgroup_" . $consistency, "koperedashboard_corporate"),
    "groupok" => $consistency === "ok",
    "canedit" => $catalog->companystatus && has_capability("moodle/course:managegroups", $coursecontext),
    "editurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/class_edit.php",
        ["id" => $id, "catalogid" => $record->catalogid, "classid" => $classid]),
    "listurl" => new moodle_url("/local/kopere_dashboard/plugins/corporate/classes.php",
        ["id" => $id, "catalogid" => $record->catalogid]),
]);
layout::page_render($context, $content, true);
