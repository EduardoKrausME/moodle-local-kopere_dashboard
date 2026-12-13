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
 * Native notification configuration form.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\form;

use koperedashboard_corporate\notification\rules;

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->libdir . "/formslib.php");

/**
 * Configure one rule, with fixed company and rule identifiers.
 */
final class notification_form extends \moodleform {
    /**
     * Define editable rule fields.
     */
    public function definition() {
        $form = $this->_form;
        $component = "koperedashboard_corporate";
        $key = $this->_customdata["rulekey"];
        foreach (["id" => PARAM_INT, "rulekey" => PARAM_ALPHA, "timemodified" => PARAM_INT] as $field => $type) {
            $form->addElement("hidden", $field, $this->_customdata[$field]);
            $form->setType($field, $type);
        }
        $form->addElement("selectyesno", "enabled", get_string("notification_enabled", $component));
        $audiences = [];
        foreach (rules::audiences($key) as $audience) {
            $audiences[$audience] = get_string("notification_audience_" . $audience, $component);
        }
        $form->addElement("select", "audience", get_string("notification_audience", $component), $audiences);
        $options = array_combine(range(1, $key === "lowcapacity" ? 100 : 30), range(1, $key === "lowcapacity" ? 100 : 30));
        if (in_array($key, ["summary", "inconsistent"], true)) {
            $form->addElement("hidden", "threshold", rules::get($key)[2]);
            $form->setType("threshold", PARAM_INT);
        } else {
            $form->addElement("select", "threshold", get_string($key === "lowcapacity"
                ? "notification_threshold_percent" : "notification_threshold_days", $component), $options);
        }
        $form->addElement("select", "intervaldays", get_string("notification_interval", $component),
            [1 => 1, 7 => 7, 14 => 14, 30 => 30]);
        $this->add_action_buttons();
    }

    /**
     * Validate rule-specific ranges and audience before persistence.
     *
     * @param array $data Submitted data.
     * @param array $files Files.
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        try {
            rules::normalize($this->_customdata["rulekey"], (int)$data["enabled"], $data["audience"],
                (int)$data["threshold"], (int)$data["intervaldays"]);
        } catch (\moodle_exception $exception) {
            $errors["threshold"] = get_string("invalidfield", "koperedashboard_corporate");
        }
        return $errors;
    }
}
