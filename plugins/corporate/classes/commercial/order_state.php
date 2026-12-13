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
 * Corporate payment lifecycle and immutable order correlation.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\commercial;

use stdClass;

/**
 * Explicit corporate states; the payment provider remains authoritative.
 */
final class order_state {
    /** Local request, no charge initiated. */
    public const DRAFT = 0;
    /** Confirmed cancellation. */
    public const CANCELLED = 1;
    /** Awaiting payment reconciliation. */
    public const PENDING = 2;
    /** Verified live payment with an owned lot. */
    public const GRANTED = 3;
    /** Verified financial reversal. */
    public const REFUNDED = 4;
    /** Frozen pending financial review. */
    public const REVIEW = 5;
    /** Sandbox receipt, no real entitlement. */
    public const TESTPAID = 6;
    /** Verified receipt awaiting an eligible catalogue. */
    public const WAITING_GRANT = 7;

    /**
     * Localized state labels.
     *
     * @return array
     */
    public static function labels(): array {
        return [0 => "commercial_blocked", 1 => "commercial_cancelled", 2 => "commercial_pending",
            3 => "commercial_granted", 4 => "commercial_refunded", 5 => "commercial_review",
            6 => "commercial_testpaid", 7 => "commercial_waitinggrant"];
    }

    /**
     * Snapshot all commercial terms, independent of mutable buyer association.
     *
     * @param stdClass $order Corporate order.
     * @return string
     */
    public static function fingerprint(stdClass $order): string {
        return hash("sha256", json_encode([(int)$order->id, (int)$order->companyid, (int)$order->catalogid,
            (int)$order->offerid, (int)$order->offerrevision, $order->currency, (int)$order->unitminor,
            (int)$order->quantity, (int)$order->totalminor, (int)$order->validdays, (int)$order->reusable],
            JSON_THROW_ON_ERROR));
    }

    /**
     * Match the provider's immutable financial contract to this exact request.
     *
     * @param stdClass $order Order.
     * @param stdClass $snapshot Verified provider record.
     * @return bool
     */
    public static function matches(stdClass $order, stdClass $snapshot): bool {
        try {
            $total = money::total((int)$order->unitminor, (int)$order->quantity);
        } catch (\moodle_exception $exception) {
            return false;
        }
        return $snapshot->source === "koperedashboard_corporate"
            && hash_equals($order->requestkey, $snapshot->reference)
            && hash_equals(self::fingerprint($order), $snapshot->fingerprint)
            && $order->currency === "BRL" && $snapshot->currency === $order->currency
            && $snapshot->amountminor === (int)$order->totalminor
            && $total === (int)$order->totalminor;
    }
}
