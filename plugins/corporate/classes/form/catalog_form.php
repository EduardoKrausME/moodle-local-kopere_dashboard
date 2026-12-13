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
 * Bulk selection of catalogue courses.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\form;

defined('MOODLE_INTERNAL') || die;

global $CFG;
require_once($CFG->libdir . "/formslib.php");

/**
 * Display only the current server-authorized page of course choices.
 */
final class catalog_form extends \moodleform {
    /**
     * Build native selection form.
     */
    public function definition() {
        $form = $this->_form;
        $form->addElement("hidden", "id", $this->_customdata["id"]);
        $form->setType("id", PARAM_INT);
        foreach ($this->_customdata["courses"] as $course) {
            $key = "selected_" . $course["id"];
            $form->addElement("advcheckbox", $key, $course["label"]);
            $form->setType($key, PARAM_BOOL);
        }
        $options = [1 => get_string("catalogactivate", "koperedashboard_corporate")];
        if (!empty($this->_customdata["courses"][0]["linked"])) {
            $options[0] = get_string("catalogdeactivate", "koperedashboard_corporate");
        }
        $form->addElement("select", "state", get_string("status", "koperedashboard_corporate"), $options);
        $form->setType("state", PARAM_INT);
        $this->add_action_buttons(false);
    }

    /**
     * Require at least one selection.
     *
     * @param array $data Form data.
     * @param array $files Uploaded files.
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $courses = $this->_customdata["courses"];
        foreach ($courses as $course) {
            if (!empty($data["selected_" . $course["id"]])) {
                return $errors;
            }
        }
        if ($courses) {
            $errors["selected_" . reset($courses)["id"]] = get_string("catalogselectrequired", "koperedashboard_corporate");
        }
        return $errors;
    }
}
