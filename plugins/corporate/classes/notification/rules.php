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
 * Allowlisted company notification rules.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\notification;

use moodle_exception;

/**
 * Fixed rule metadata. Threshold units are days except for low capacity (percent).
 */
final class rules {
    /** @var array Supported rules, source permission and allowed audience. */
    public const DEFINITIONS = [
        "expiring" => ["managelicenses", "manager", 30, 7],
        "expired" => ["managelicenses", "manager", 30, 7],
        "lowcapacity" => ["managelicenses", "manager", 10, 7],
        "classstart" => ["manageclasses", "student", 7, 7],
        "classend" => ["manageclasses", "both", 7, 7],
        "inactive" => ["viewprogress", "both", 15, 7],
        "pending" => ["viewprogress", "student", 7, 7],
        "completed" => ["viewprogress", "student", 30, 7],
        "certificate" => ["viewcertificates", "student", 30, 7],
        "inconsistent" => ["manageenrolments", "manager", 7, 7],
        "summary" => ["managelicenses", "manager", 7, 7],
    ];

    /**
     * Require a known rule.
     *
     * @param string $key Rule.
     * @return array
     */
    public static function get(string $key): array {
        if (!isset(self::DEFINITIONS[$key])) {
            throw new moodle_exception("invalidfield", "koperedashboard_corporate");
        }
        return self::DEFINITIONS[$key];
    }

    /**
     * Allowed recipient categories.
     *
     * @param string $key Rule.
     * @return array
     */
    public static function audiences(string $key): array {
        $audience = self::get($key)[1];
        return $audience === "both" ? ["manager", "student", "both"] : [$audience];
    }

    /**
     * Normalize configured values with strict bounded ranges.
     *
     * @param string $key Rule.
     * @param int $enabled Enabled flag.
     * @param string $audience Audience.
     * @param int $threshold Days or percent.
     * @param int $intervaldays Repeat period.
     * @return array
     */
    public static function normalize(string $key, int $enabled, string $audience, int $threshold, int $intervaldays): array {
        if (!in_array($enabled, [0, 1], true) || !in_array($audience, self::audiences($key), true)
                || $threshold < 1 || $threshold > ($key === "lowcapacity" ? 100 : 30)
                || !in_array($intervaldays, [1, 7, 14, 30], true)) {
            throw new moodle_exception("invalidfield", "koperedashboard_corporate");
        }
        return ["enabled" => $enabled, "audience" => $audience, "threshold" => $threshold, "intervaldays" => $intervaldays];
    }
}
