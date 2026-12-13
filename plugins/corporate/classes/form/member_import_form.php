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
 * CSV upload form.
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
 * Upload a bounded CSV file for server-side preview.
 */
final class member_import_form extends \moodleform {
    /**
     * Define upload form.
     */
    public function definition() {
        $form = $this->_form;
        $form->addElement("hidden", "id", $this->_customdata["id"]);
        $form->setType("id", PARAM_INT);
        $form->addElement("filepicker", "csv", get_string("csvfile", "koperedashboard_corporate"), null, [
            "accepted_types" => [".csv"], "maxbytes" => 262144,
        ]);
        $form->addRule("csv", null, "required", null, "server");
        $this->add_action_buttons(false, get_string("preview", "koperedashboard_corporate"));
    }
}
