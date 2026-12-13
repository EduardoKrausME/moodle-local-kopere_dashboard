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
 * Corporate commercial administration event.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\event;

/**
 * Record commercial administration without including payment details or personal data.
 */
final class commercial_changed extends \core\event\base {
    /**
     * Initialize metadata.
     */
    protected function init() {
        $this->data["crud"] = "u";
        $this->data["edulevel"] = self::LEVEL_OTHER;
    }

    /**
     * Localized event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string("eventcommercialchanged", "koperedashboard_corporate");
    }

    /**
     * Describe an authorized commercial action.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id {$this->userid} changed corporate commercial data.";
    }
}
