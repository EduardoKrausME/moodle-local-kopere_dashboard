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
 * Native company class form.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\form;

use koperedashboard_corporate\service\class_terms;

defined('MOODLE_INTERNAL') || die;

global $CFG;
require_once($CFG->libdir . "/formslib.php");

/**
 * Edit corporate metadata without participant or academic controls.
 */
final class class_form extends \moodleform {
    /**
     * Define form fields.
     */
    public function definition() {
        $form = $this->_form;
        foreach (["id", "catalogid", "classid", "revision"] as $key) {
            $form->addElement("hidden", $key);
            $form->setType($key, PARAM_INT);
        }
        foreach (["name", "idnumber", "capacity"] as $key) {
            $form->addElement("text", $key, get_string("class" . $key, "koperedashboard_corporate"));
            $form->setType($key, $key === "capacity" ? PARAM_INT : PARAM_TEXT);
            $form->addRule($key, null, "required", null, "server");
        }
        $form->addElement("textarea", "description", get_string("description"), ["rows" => 4, "cols" => 50]);
        $form->setType("description", PARAM_TEXT);
        foreach (["timestart", "timeend"] as $key) {
            $form->addElement("date_time_selector", $key, get_string("class" . $key, "koperedashboard_corporate"),
                ["optional" => true]);
        }
        $form->addElement("select", "status", get_string("status", "koperedashboard_corporate"), [
            1 => get_string("active", "koperedashboard_corporate"),
            0 => get_string("inactive", "koperedashboard_corporate"),
        ]);
        $form->setType("status", PARAM_INT);
        $form->addElement("static", "hint", "", get_string("classnotice", "koperedashboard_corporate"));
        $this->add_action_buttons();
    }

    /**
     * Validate metadata on the server.
     *
     * @param array $data Submitted values.
     * @param array $files Uploaded files.
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        try {
            class_terms::normalize((object)$data);
        } catch (\moodle_exception $exception) {
            $errors["name"] = get_string($exception->errorcode, "koperedashboard_corporate");
        }
        return $errors;
    }
}
