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
 * Native Moodle company form.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\form;

use koperedashboard_corporate\customfield\company_handler;
use koperedashboard_corporate\service\company_logo;
use koperedashboard_corporate\service\company_service;

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->libdir . "/formslib.php");

/**
 * Company data entry form.
 */
final class company_form extends \moodleform {
    /**
     * Define editable company fields.
     */
    public function definition() {
        $mform = $this->_form;
        $id = (int)$this->_customdata["id"];
        $mform->addElement("hidden", "id", $id);
        $mform->setType("id", PARAM_INT);
        $mform->addElement("header", "identity", get_string("identity", "koperedashboard_corporate"));
        foreach (["name" => 255, "idnumber" => 100, "taxid" => 64] as $field => $max) {
            $mform->addElement("text", $field, get_string($field, "koperedashboard_corporate"), ["maxlength" => $max]);
            $mform->setType($field, PARAM_TEXT);
        }
        $mform->addRule("name", null, "required", null, "server");
        $mform->addRule("idnumber", null, "required", null, "server");
        $countries = ["" => get_string("choose")] + get_string_manager()->get_list_of_countries();
        $mform->addElement("select", "country", get_string("country"), $countries);
        $mform->addElement("filemanager", "logo", get_string("logo", "koperedashboard_corporate"), null, company_logo::options());
        $mform->addElement("header", "contacts", get_string("contacts", "koperedashboard_corporate"));
        foreach (["email" => 254, "phone" => 50, "city" => 120, "postcode" => 20] as $field => $max) {
            $mform->addElement("text", $field, get_string($field, "koperedashboard_corporate"), ["maxlength" => $max]);
            $mform->setType($field, PARAM_TEXT);
        }
        $mform->addElement("textarea", "address", get_string("address", "koperedashboard_corporate"));
        $mform->setType("address", PARAM_TEXT);
        $mform->addElement("text", "contactuserid", get_string("contactuserid", "koperedashboard_corporate"));
        $mform->setType("contactuserid", PARAM_INT);
        $mform->addHelpButton("contactuserid", "contactuserid", "koperedashboard_corporate");
        if ($id && !(new \koperedashboard_corporate\access\company_access())->is_global_manager()) {
            $mform->hardFreeze(["idnumber", "contactuserid"]);
        }
        company_handler::create()->instance_form_definition($mform, $id);
        $this->add_action_buttons();
    }

    /**
     * Validate the fixed company scope and field values.
     *
     * @param array $data Form data.
     * @param array $files Uploaded files.
     * @return array
     */
    public function validation($data, $files) {
        $id = (int)$this->_customdata["id"];
        $data["id"] = $id;
        return array_merge(parent::validation($data, $files), (new company_service())->validate($data, $id),
            company_handler::create()->instance_form_validation($data, $files));
    }
}
