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
 * Manager permission editing form.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\form;

use koperedashboard_corporate\service\manager_service;

defined('MOODLE_INTERNAL') || die;

global $CFG;
require_once($CFG->libdir . "/formslib.php");

/**
 * Edit only supported, delegable company operations.
 */
final class manager_form extends \moodleform {
    /**
     * Define the form.
     */
    public function definition() {
        $form = $this->_form;
        $companyid = (int)$this->_customdata["companyid"];
        $userid = (int)$this->_customdata["userid"];
        foreach (["id" => $companyid, "userid" => $userid] as $key => $value) {
            $form->addElement("hidden", $key, $value);
            $form->setType($key, PARAM_INT);
        }
        $service = new manager_service();
        foreach (array_keys($service->delegable($companyid)) as $key) {
            $form->addElement("advcheckbox", $key, get_string("permission_" . $key, "koperedashboard_corporate"));
            $form->setType($key, PARAM_BOOL);
        }
        $form->addElement("static", "hint", "", get_string("managerformhint", "koperedashboard_corporate"));
        $this->add_action_buttons();
    }

    /**
     * Require view for any other operation.
     *
     * @param array $data Form values.
     * @param array $files Uploaded files.
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (empty($data["view"])) {
            $companyid = (int)$this->_customdata["companyid"];
            foreach (array_keys((new manager_service())->delegable($companyid)) as $key) {
                if ($key !== "view" && !empty($data[$key])) {
                    $errors["view"] = get_string("managerrequiresview", "koperedashboard_corporate");
                    break;
                }
            }
        }
        return $errors;
    }
}
