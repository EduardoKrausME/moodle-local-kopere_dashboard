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
 * Native finite corporate offer form.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\form;

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->libdir . "/formslib.php");

/**
 * Edit exact commercial terms with optimistic revision.
 */
final class offer_form extends \moodleform {
    /**
     * Define offer terms.
     */
    public function definition() {
        $form = $this->_form;
        $component = "koperedashboard_corporate";
        foreach (["id", "catalogid", "revision"] as $key) {
            $form->addElement("hidden", $key, $this->_customdata[$key]);
            $form->setType($key, PARAM_INT);
        }
        $form->addElement("select", "currency", get_string("commercial_currency", $component), ["BRL" => "BRL"]);
        $form->addElement("text", "price", get_string("commercial_price", $component), ["maxlength" => 10]);
        $form->setType("price", PARAM_RAW_TRIMMED);
        $form->addRule("price", null, "required", null, "server");
        foreach (["minquantity", "maxquantity", "validdays"] as $key) {
            $form->addElement("text", $key, get_string("commercial_" . $key, $component));
            $form->setType($key, PARAM_INT);
            $form->addRule($key, null, "required", null, "server");
        }
        $form->addElement("selectyesno", "reusable", get_string("commercial_reusable", $component));
        $form->addElement("selectyesno", "status", get_string("commercial_active", $component));
        $this->add_action_buttons();
    }
}
