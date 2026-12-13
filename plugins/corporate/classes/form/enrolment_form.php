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
 * Scoped batch enrolment preview form.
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
 * Select only the current authorized page of collaborators.
 */
final class enrolment_form extends \moodleform {
    /**
     * Define the form.
     */
    public function definition() {
        $form = $this->_form;
        $form->addElement("select", "operation", get_string("actions"), [
            "enrol" => get_string("enrolaction_enrol", "koperedashboard_corporate"),
            "transfer" => get_string("enrolaction_transfer", "koperedashboard_corporate"),
            "suspend" => get_string("enrolaction_suspend", "koperedashboard_corporate"),
            "repair" => get_string("enrolaction_repair", "koperedashboard_corporate"),
        ]);
        $form->setType("operation", PARAM_ALPHA);
        $form->addElement("select", "classid", get_string("classes", "koperedashboard_corporate"),
            [0 => get_string("none")] + $this->_customdata["classes"]);
        $form->setType("classid", PARAM_INT);
        $form->disabledIf("classid", "operation", "eq", "suspend");
        $form->disabledIf("classid", "operation", "eq", "repair");
        foreach ($this->_customdata["members"] as $member) {
            $key = "selected_" . $member["userid"];
            $form->addElement("advcheckbox", $key, $member["label"]);
            $form->setType($key, PARAM_BOOL);
        }
        $this->add_action_buttons(false, get_string("csvpreview", "koperedashboard_corporate"));
    }

    /**
     * Require a selection.
     *
     * @param array $data Form data.
     * @param array $files Uploaded files.
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        foreach ($this->_customdata["members"] as $member) {
            if (!empty($data["selected_" . $member["userid"]])) {
                return $errors;
            }
        }
        $errors["operation"] = get_string("enrolselectrequired", "koperedashboard_corporate");
        return $errors;
    }
}
