<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Read-only Kopere Pay compatibility detection.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\commercial;

/**
 * Kopere Pay 8.2.0 has course/cohort checkout, not a corporate order settlement API.
 * Never call its enrolment checkout, callbacks, administrative status mutators or gateway clients.
 */
final class kopere_pay_provider implements provider {
    /**
     * Detect the installed plugin and known offering API; checkout remains blocked.
     *
     * @return string
     */
    public function status(): string {
        $version = get_config("local_kopere_pay", "version");
        if (!$version || !\core_component::get_plugin_directory("local", "kopere_pay")) {
            return "commercial_provider_missing";
        }
        if ((int)$version !== 2026110300
                || !is_callable(["\\local_kopere_pay\\mcp\\offering_service", "get"])) {
            return "commercial_provider_unknown";
        }
        return "commercial_provider_incompatible";
    }
}
