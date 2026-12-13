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
 * Non-payable purchase request form.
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
 * Submit a request only; no payment data or externally supplied price is accepted.
 */
final class purchase_form extends \moodleform {
    /**
     * Define quantity and immutable offer revision.
     */
    public function definition() {
        $form = $this->_form;
        $component = "koperedashboard_corporate";
        foreach (["id", "catalogid", "revision"] as $key) {
            $form->addElement("hidden", $key, $this->_customdata[$key]);
            $form->setType($key, PARAM_INT);
        }
        $form->addElement("hidden", "requestkey", bin2hex(random_bytes(32)));
        $form->setType("requestkey", PARAM_ALPHANUM);
        $form->addElement("text", "quantity", get_string("commercial_quantity", $component));
        $form->setType("quantity", PARAM_INT);
        $form->addRule("quantity", null, "required", null, "server");
        $form->setDefault("quantity", $this->_customdata["minquantity"]);
        $this->add_action_buttons(true, get_string("commercial_request", $component));
    }
}
