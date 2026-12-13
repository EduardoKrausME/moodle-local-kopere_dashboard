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
 * Catalogue deactivated event.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\event;

/**
 * Catalogue link deactivated.
 */
final class catalog_deactivated extends \core\event\base {
    /**
     * Initialize event.
     */
    protected function init() {
        $this->data["crud"] = "u";
        $this->data["edulevel"] = self::LEVEL_OTHER;
        $this->data["objecttable"] = "koperedashboard_corp_course";
    }

    /**
     * Return localized name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string("eventcatalogdeactivated", "koperedashboard_corporate");
    }

    /**
     * Describe event.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id {$this->userid} deactivated catalogue link {$this->objectid}.";
    }

    /**
     * Return link to authorized catalogue.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url("/local/kopere_dashboard/plugins/corporate/catalog.php",
            ["id" => $this->other["companyid"]]);
    }

    /**
     * No backup mapping for company links.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ["db" => "koperedashboard_corp_course", "restore" => self::NOT_MAPPED];
    }
}
