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
 * Read-only certificate provider contract.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\certificate;

use stdClass;
use stored_file;

/**
 * Providers return existing issues and existing documents, never issue new certificates.
 */
interface provider {
    /**
     * Check optional provider availability.
     *
     * @return bool
     */
    public function available(): bool;

    /**
     * Return report-authorized activity IDs in a course.
     *
     * @param int $courseid Native course.
     * @return array
     */
    public function activities(int $courseid): array;

    /**
     * Read issued records for a bounded participant batch.
     *
     * @param int $courseid Course.
     * @param array $userids Authorized user IDs.
     * @param array $cmids Authorized module IDs.
     * @param int $from Inclusive timestamp.
     * @param int $until Exclusive timestamp or zero.
     * @return iterable
     */
    public function issues(int $courseid, array $userids, array $cmids, int $from, int $until): iterable;

    /**
     * Read one existing issuance, without creating it.
     *
     * @param int $issueid Issue ID.
     * @param int $courseid Course.
     * @return stdClass|false
     */
    public function find(int $issueid, int $courseid);

    /**
     * Recheck native permission and participant activity visibility.
     *
     * @param stdClass $issue Existing issue.
     * @param int $courseid Course.
     * @return bool
     */
    public function permits(stdClass $issue, int $courseid): bool;

    /**
     * Locate the current stored original, without generation or writes.
     *
     * @param stdClass $issue Authorized issue.
     * @return stored_file|null
     */
    public function document(stdClass $issue): ?stored_file;
}
