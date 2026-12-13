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
 * Notification candidate provider contract.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\notification;

use stdClass;

/**
 * Providers evaluate current source data and return only authorized generic notice candidates.
 */
interface provider {
    /**
     * Read a bounded keyset page.
     *
     * @param stdClass $rule Rule configuration.
     * @param int $limit Candidate limit.
     * @return array
     */
    public function candidates(stdClass $rule, int $limit): array;

    /**
     * Evaluate one candidate for the configured audience.
     *
     * @param stdClass $rule Rule configuration.
     * @param stdClass $candidate Candidate identity.
     * @param int $now Current time.
     * @return iterable
     */
    public function notices(stdClass $rule, stdClass $candidate, int $now): iterable;
}
