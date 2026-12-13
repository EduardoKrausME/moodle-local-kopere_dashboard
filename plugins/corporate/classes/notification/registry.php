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
 * Fixed notification provider registry.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\notification;

/**
 * Instantiate only known rule providers.
 */
final class registry {
    /**
     * Select a supported provider.
     *
     * @param string $key Rule key.
     * @return provider
     */
    public function get(string $key): provider {
        rules::get($key);
        if (in_array($key, ["expiring", "expired", "lowcapacity", "summary"], true)) {
            return new licence_provider();
        }
        return new participant_provider();
    }
}
