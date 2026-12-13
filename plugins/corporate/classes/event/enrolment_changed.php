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
 * Corporate enrolment change event.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\event;

/**
 * Record administrative enrolment changes in the system context.
 */
final class enrolment_changed extends \core\event\base {
    /**
     * Initialize metadata.
     */
    protected function init() {
        $this->data["crud"] = "u";
        $this->data["edulevel"] = self::LEVEL_OTHER;
        $this->data["objecttable"] = "koperedashboard_corp_enrol";
    }

    /**
     * Return event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string("eventenrolmentchanged", "koperedashboard_corporate");
    }

    /**
     * Describe change.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id {$this->userid} changed corporate enrolment {$this->objectid}.";
    }

    /**
     * No course backup mapping.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ["db" => "koperedashboard_corp_enrol", "restore" => self::NOT_MAPPED];
    }
}
