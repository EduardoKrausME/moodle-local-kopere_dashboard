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
 * Moodle form for manual account creation.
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
 * Limit user creation to explicit identity fields.
 */
final class member_create_form extends \moodleform {
    /**
     * Define account fields.
     */
    public function definition() {
        $form = $this->_form;
        $form->addElement("hidden", "id", $this->_customdata["id"]);
        $form->setType("id", PARAM_INT);
        foreach (["username" => PARAM_USERNAME, "firstname" => PARAM_TEXT, "lastname" => PARAM_TEXT,
                "email" => PARAM_EMAIL] as $key => $type) {
            $form->addElement("text", $key, get_string($key));
            $form->setType($key, $type);
            $form->addRule($key, null, "required", null, "server");
        }
        $form->addElement("static", "hint", "", get_string("newaccounthint", "koperedashboard_corporate"));
        $this->add_action_buttons();
    }
}
