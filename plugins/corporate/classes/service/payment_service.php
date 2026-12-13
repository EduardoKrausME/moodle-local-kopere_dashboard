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
 * Corporate checkout and reconciliation through the actual Kopere Pay contract.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use koperedashboard_corporate\commercial\access;
use koperedashboard_corporate\commercial\kopere_pay_provider;
use koperedashboard_corporate\commercial\order_state;
use koperedashboard_corporate\repository\commercial_repository;
use moodle_exception;
use stdClass;

/**
 * Reserve the local order before checkout. Payment lock precedes company lock during reconciliation.
 */
final class payment_service {
    /** @var kopere_pay_provider Versioned provider used by all financial operations. */
    private kopere_pay_provider $provider;

    /**
     * Construct with the real provider by default; integration tests may inject the transport.
     *
     * @param kopere_pay_provider|null $provider Payment provider.
     */
    public function __construct(?kopere_pay_provider $provider = null) {
        $this->provider = $provider ?? new kopere_pay_provider();
    }

    /**
     * Initiate or resume the exact buyer's immutable order.
     *
     * @param int $companyid Company.
     * @param int $orderid Order.
     * @return string|null
     */
    public function checkout(int $companyid, int $orderid): ?string {
        $provider = $this->provider;
        if (!$provider->checkout_allowed()) {
            throw new moodle_exception("commercial_provider_disabled", "koperedashboard_corporate");
        }
        $order = (new member_service())->locked(function() use ($companyid, $orderid) {
            global $DB;
            $order = (new commercial_repository())->order($companyid, $orderid, "purchaselicenses");
            (new access())->course($companyid, (int)$order->catalogid, true);
            if (!in_array((int)$order->status, [order_state::DRAFT, order_state::PENDING], true)) {
                throw new moodle_exception("commercial_changed", "koperedashboard_corporate");
            }
            $DB->update_record("koperedashboard_corp_order", (object)["id" => $orderid,
                "status" => order_state::PENDING, "timemodified" => time()]);
            return $order;
        });
        $api = $provider->api();
        // Recheck after leaving the company transaction, before making any external call.
        (new commercial_repository())->order($companyid, $orderid, "purchaselicenses");
        (new access())->course($companyid, (int)$order->catalogid, true);
        $api->prepare("koperedashboard_corporate", $order->requestkey, order_state::fingerprint($order),
            (int)$order->totalminor);
        $url = $api->checkout("koperedashboard_corporate", $order->requestkey);
        $this->reconcile($orderid);
        // The hosted invoice must not be disclosed after buyer authorization is revoked.
        (new commercial_repository())->order($companyid, $orderid, "purchaselicenses");
        (new access())->course($companyid, (int)$order->catalogid, true);
        return $url;
    }

    /**
     * Cancel a local draft or ask the provider to cancel a pending charge.
     *
     * @param int $companyid Company.
     * @param int $orderid Order.
     */
    public function cancel(int $companyid, int $orderid): void {
        $order = (new commercial_repository())->order($companyid, $orderid, "purchaselicenses");
        if ((int)$order->status === order_state::DRAFT || (int)$order->status === order_state::CANCELLED) {
            (new commercial_service())->cancel($companyid, $orderid);
            return;
        }
        if ((int)$order->status !== order_state::PENDING) {
            throw new moodle_exception("commercial_changed", "koperedashboard_corporate");
        }
        $this->provider->api()->cancel("koperedashboard_corporate", $order->requestkey);
        $this->reconcile($orderid);
    }

    /**
     * Request a full refund through the real financial API, never via an academic cancellation.
     *
     * @param int $companyid Company.
     * @param int $orderid Order.
     */
    public function refund(int $companyid, int $orderid): void {
        $access = new access();
        $access->require_operation($companyid, "manageoffers");
        $order = (new commercial_repository())->order($companyid, $orderid);
        if (!in_array((int)$order->status, [order_state::GRANTED, order_state::WAITING_GRANT, order_state::TESTPAID], true)) {
            throw new moodle_exception("commercial_changed", "koperedashboard_corporate");
        }
        $api = $this->provider->api();
        $api->refund("koperedashboard_corporate", $order->requestkey, function($snapshot) use ($companyid, $orderid) {
            (new member_service())->locked(function() use ($companyid, $orderid, $snapshot) {
                (new access())->require_operation($companyid, "manageoffers");
                $fresh = (new commercial_repository())->order($companyid, $orderid);
                if (!order_state::matches($fresh, $snapshot)) {
                    throw new moodle_exception("commercial_changed", "koperedashboard_corporate");
                }
                $this->apply($fresh, $snapshot);
            });
        });
        $this->reconcile($orderid);
    }

    /**
     * Refresh trusted provider data and apply it atomically under the existing company lock.
     * Only scheduled tasks and scoped server-side controllers call this method.
     *
     * @param int $orderid Internal order ID.
     */
    public function reconcile(int $orderid): void {
        global $DB;
        $provider = $this->provider;
        if (!$provider->compatible()) {
            return;
        }
        $order = $DB->get_record("koperedashboard_corp_order", ["id" => $orderid], "*", MUST_EXIST);
        if ((int)$order->status === order_state::DRAFT
                || ((int)$order->status === order_state::CANCELLED && !$order->lastcheck)) {
            return;
        }
        $provider->api()->reconcile("koperedashboard_corporate", $order->requestkey,
            function($snapshot) use ($orderid) {
                (new member_service())->locked(function() use ($orderid, $snapshot) {
                    global $DB;
                    $fresh = $DB->get_record("koperedashboard_corp_order", ["id" => $orderid], "*", MUST_EXIST);
                    if ((int)$fresh->status === order_state::DRAFT
                            || ((int)$fresh->status === order_state::CANCELLED && !$fresh->lastcheck) || !$snapshot) {
                        $DB->set_field("koperedashboard_corp_order", "lastcheck", time(), ["id" => $orderid]);
                        return;
                    }
                    $this->apply($fresh, $snapshot);
                });
                return null;
            });
    }

    /**
     * Apply a verified immutable payment snapshot. Never reactivate frozen lots automatically.
     *
     * @param stdClass $order Fresh local order.
     * @param stdClass $snapshot Provider snapshot from the locked API callback.
     */
    private function apply(stdClass $order, stdClass $snapshot): void {
        global $DB;
        $state = (int)$order->status;
        if (!order_state::matches($order, $snapshot)) {
            $state = order_state::REVIEW;
        } else if ($snapshot->status === "refunded") {
            $state = order_state::REFUNDED;
        } else if ($snapshot->status === "review" || ($order->licenseid && $snapshot->status !== "paid")) {
            $state = order_state::REVIEW;
        } else if ($snapshot->status === "cancelled" && !$order->licenseid && $state !== order_state::REFUNDED) {
            // Verified unpaid cancellation may resolve an uncertain cancellation, never a refunded lot.
            $state = order_state::CANCELLED;
        } else if ($state === order_state::REFUNDED || $state === order_state::REVIEW) {
            // Keep the order frozen until a separate authorized financial review.
            $state = (int)$order->status;
        } else if ($state === order_state::CANCELLED) {
            $state = in_array($snapshot->status, ["paid", "testpaid"], true) ? order_state::REVIEW : order_state::CANCELLED;
        } else if ($snapshot->status === "testpaid" && $snapshot->sandbox) {
            $state = order_state::TESTPAID;
        } else if ($snapshot->status === "paid" && $snapshot->paidat > 0 && $snapshot->paidat <= time()
                && !$snapshot->sandbox && in_array($state, [order_state::PENDING, order_state::GRANTED,
                    order_state::WAITING_GRANT], true)) {
            if ($order->licenseid) {
                $state = order_state::GRANTED;
            } else {
                $order->licenseid = $this->grant($order, $snapshot->paidat);
                $state = $order->licenseid ? order_state::GRANTED : order_state::WAITING_GRANT;
            }
        } else if (in_array($snapshot->status, ["paid", "testpaid"], true)) {
            $state = order_state::REVIEW;
        }
        if ($order->licenseid && in_array($state, [order_state::REFUNDED, order_state::REVIEW], true)) {
            $this->freeze($order);
        }
        $DB->update_record("koperedashboard_corp_order", (object)["id" => $order->id,
            "licenseid" => $order->licenseid, "status" => $state, "lastcheck" => time(),
            "timemodified" => $state === (int)$order->status ? $order->timemodified : time()]);
        if ($state !== (int)$order->status) {
            $context = \context_system::instance();
            \local_kopere_dashboard\audit\manager::log("koperedashboard_corporate", "commercial_payment_changed",
                "koperedashboard_corp_order", (int)$order->id, "", $context->id,
                ["companyid" => (int)$order->companyid, "before" => (int)$order->status, "after" => $state]);
            \koperedashboard_corporate\event\commercial_changed::create([
                "context" => $context, "other" => ["companyid" => (int)$order->companyid, "action" => "payment_changed"],
            ])->trigger();
        }
    }

    /**
     * Create exactly one new finite lot; no allocations, users or enrolments are touched.
     *
     * @param stdClass $order Verified corporate order.
     * @param int $paidat Verified receipt observation time.
     * @return int|null
     */
    private function grant(stdClass $order, int $paidat): ?int {
        global $DB;
        if (!\local_kopere_dashboard\api\subplugin_manager::is_plugin_enabled("koperedashboard_corporate")
                || !(new \koperedashboard_corporate\notification\recipient_access())->course(
                    (int)$order->companyid, (int)$order->catalogid)) {
            return null;
        }
        $key = hash("sha256", "commercial-grant:" . $order->requestkey);
        $prior = $DB->get_record("koperedashboard_corp_ledger", ["companyid" => $order->companyid, "requestkey" => $key]);
        if ($prior) {
            throw new moodle_exception("commercial_changed", "koperedashboard_corporate");
        }
        if ($order->validdays < 1 || $order->validdays > 3650 || $order->quantity < 1 || $order->quantity > 100000) {
            throw new moodle_exception("commercial_invalid", "koperedashboard_corporate");
        }
        $terms = license_terms::normalize((object)["quantity" => (int)$order->quantity, "unlimited" => 0,
            "reusable" => (int)$order->reusable, "status" => 1, "validfrom" => $paidat,
            "validuntil" => $paidat + (int)$order->validdays * DAYSECS]);
        $record = (object)($terms + ["companyid" => $order->companyid, "catalogid" => $order->catalogid,
            "revision" => 1, "timecreated" => time(), "timemodified" => time()]);
        $id = (int)$DB->insert_record("koperedashboard_corp_license", $record);
        (new license_history())->record((int)$order->companyid, $id, $key, order_state::fingerprint($order), null, $record);
        return $id;
    }

    /**
     * Disable further use of a refunded or disputed lot without modifying existing allocations.
     *
     * @param stdClass $order Order.
     */
    private function freeze(stdClass $order): void {
        global $DB;
        $before = $DB->get_record("koperedashboard_corp_license", ["id" => $order->licenseid,
            "companyid" => $order->companyid, "catalogid" => $order->catalogid], "*", MUST_EXIST);
        if (!$before->status) {
            return;
        }
        $after = clone $before;
        $after->status = 0;
        $after->revision++;
        $after->timemodified = time();
        $DB->update_record("koperedashboard_corp_license", $after);
        (new license_history())->record((int)$order->companyid, (int)$before->id,
            hash("sha256", "commercial-freeze:" . $order->requestkey), order_state::fingerprint($order), $before, $after);
    }
}
