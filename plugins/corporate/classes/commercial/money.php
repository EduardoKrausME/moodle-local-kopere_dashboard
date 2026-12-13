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
 * Exact bounded commercial arithmetic.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\commercial;

use moodle_exception;

/**
 * Store BRL in integer centavos; never use floating point for monetary calculations.
 */
final class money {
    /** Maximum total in centavos, below the database and PHP integer bounds. */
    public const MAX_MINOR = 999999999;

    /**
     * Parse canonical decimal input.
     *
     * @param string $value Decimal price.
     * @param string $currency Currency.
     * @return int
     */
    public static function parse(string $value, string $currency): int {
        if ($currency !== "BRL" || !preg_match("/^(0|[1-9][0-9]{0,6})[.,]([0-9]{2})$/D", $value, $matches)) {
            throw new moodle_exception("commercial_invalid", "koperedashboard_corporate");
        }
        $minor = (int)$matches[1] * 100 + (int)$matches[2];
        if ($minor < 1 || $minor > self::MAX_MINOR) {
            throw new moodle_exception("commercial_invalid", "koperedashboard_corporate");
        }
        return $minor;
    }

    /**
     * Multiply exact integer values with overflow protection.
     *
     * @param int $unit Unit price.
     * @param int $quantity Units.
     * @return int
     */
    public static function total(int $unit, int $quantity): int {
        if ($unit < 1 || $quantity < 1 || $quantity > 100000 || $unit > intdiv(self::MAX_MINOR, $quantity)) {
            throw new moodle_exception("commercial_invalid", "koperedashboard_corporate");
        }
        return $unit * $quantity;
    }

    /**
     * Format exact minor units for display, without rounding.
     *
     * @param int $minor Minor units.
     * @return string
     */
    public static function decimal(int $minor): string {
        return intdiv($minor, 100) . "." . str_pad((string)($minor % 100), 2, "0", STR_PAD_LEFT);
    }
}
