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
 * Read-only academic progress service.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

/**
 * Share the inactivity window between reporting and unattended reminders.
 */
final class inactivity {
    /**
     * Determine whether the complete inactivity window elapsed since access or enrolment.
     *
     * @param int $lastaccess Last native course access, or zero when never accessed.
     * @param int $bindingcreated Corporate enrolment creation time.
     * @param int $now Current timestamp.
     * @param int $days Positive inactivity window.
     * @return bool
     */
    public static function is_due(int $lastaccess, int $bindingcreated, int $now, int $days): bool {
        return $bindingcreated > 0 && $days > 0 && max($lastaccess, $bindingcreated) <= $now - $days * DAYSECS;
    }
}
