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
 * Licence terms and allocation accounting.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use moodle_exception;
use stdClass;

/**
 * Pure licence terms validation and availability calculation.
 */
final class license_terms {
    /** Allocation was released. */
    public const RELEASED = 0;
    /** Allocation remains committed. */
    public const COMMITTED = 1;
    /** Allocation was consumed. */
    public const CONSUMED = 2;

    /**
     * Normalize allowed commercial terms without accepting arbitrary properties.
     *
     * @param stdClass $data Submitted fields.
     * @return array
     */
    public static function normalize(stdClass $data): array {
        $terms = [];
        foreach (["quantity", "unlimited", "reusable", "validfrom", "validuntil", "status"] as $key) {
            $value = $data->$key ?? null;
            if (!is_int($value) && (!is_string($value) || !ctype_digit($value))) {
                throw new moodle_exception("invalidlicenseterms", "koperedashboard_corporate");
            }
            $terms[$key] = (int)$value;
        }
        foreach (["unlimited", "reusable", "status"] as $key) {
            if (!in_array($terms[$key], [0, 1], true)) {
                throw new moodle_exception("invalidlicenseterms", "koperedashboard_corporate");
            }
        }
        if ($terms["quantity"] < 0 || $terms["quantity"] > 1000000000
                || (!$terms["unlimited"] && !$terms["quantity"])) {
            throw new moodle_exception("invalidlicenseterms", "koperedashboard_corporate");
        }
        if ($terms["validfrom"] < 0 || $terms["validuntil"] < 0
                || ($terms["validuntil"] && $terms["validuntil"] <= $terms["validfrom"])) {
            throw new moodle_exception("invalidlicenseterms", "koperedashboard_corporate");
        }
        if ($terms["unlimited"]) {
            $terms["quantity"] = 0;
        }
        return $terms;
    }

    /**
     * Calculate usage from allocation rows, not cached counters.
     * A non-reusable lot counts released allocations too.
     *
     * @param stdClass $license Lot record.
     * @param iterable $allocations Allocation records.
     * @param int $now Current time.
     * @param bool $enabled Company and catalogue are active.
     * @return array
     */
    public static function availability(stdClass $license, iterable $allocations, int $now, bool $enabled): array {
        $used = 0;
        foreach ($allocations as $allocation) {
            $units = (int)$allocation->units;
            $status = (int)$allocation->status;
            if ($units <= 0 || !in_array($status, [self::RELEASED, self::COMMITTED, self::CONSUMED], true)) {
                throw new moodle_exception("invalidallocation", "koperedashboard_corporate");
            }
            if (!$license->reusable || $status !== self::RELEASED) {
                $used += $units;
            }
        }
        $valid = $enabled && (int)$license->status === 1 && $now >= (int)$license->validfrom
            && (!(int)$license->validuntil || $now < (int)$license->validuntil);
        $unlimited = (bool)$license->unlimited;
        $remaining = $unlimited ? null : max(0, (int)$license->quantity - $used);
        return [
            "used" => $used,
            "valid" => $valid,
            "remaining" => $remaining,
            "available" => $valid ? $remaining : 0,
            "unlimited" => $valid && $unlimited,
            "overcommitted" => !$unlimited && $used > (int)$license->quantity,
        ];
    }
}
