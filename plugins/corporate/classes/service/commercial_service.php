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
 * Corporate offers and non-payable purchase requests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use context_system;
use koperedashboard_corporate\commercial\access;
use koperedashboard_corporate\commercial\money;
use koperedashboard_corporate\repository\commercial_repository;
use local_kopere_dashboard\audit\manager;
use moodle_exception;
use stdClass;

/**
 * Preserve exact commercial snapshots without calling an unsafe course checkout.
 */
final class commercial_service {
    /** Request exists but payment is unavailable. */
    public const BLOCKED = 0;
    /** Request cancelled locally; no payment ever initiated. */
    public const CANCELLED = 1;

    /**
     * Save one finite licence offer under the existing company mutation lock.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue.
     * @param stdClass $data Offer terms.
     * @param int $revision Expected revision.
     * @return int
     */
    public function save_offer(int $companyid, int $catalogid, stdClass $data, int $revision): int {
        $access = new access();
        $access->require_operation($companyid, "manageoffers");
        foreach (["minquantity", "maxquantity", "validdays", "reusable", "status"] as $field) {
            $value = $data->$field ?? null;
            if (!is_int($value) && (!is_string($value) || !ctype_digit($value) || strlen($value) > 10)) {
                throw new moodle_exception("commercial_invalid", "koperedashboard_corporate");
            }
        }
        $terms = [
            "currency" => (string)$data->currency,
            "unitminor" => money::parse((string)$data->price, (string)$data->currency),
            "minquantity" => (int)$data->minquantity, "maxquantity" => (int)$data->maxquantity,
            "validdays" => (int)$data->validdays, "reusable" => (int)$data->reusable, "status" => (int)$data->status,
        ];
        if ($terms["minquantity"] < 1 || $terms["minquantity"] > $terms["maxquantity"]
                || $terms["maxquantity"] > 100000 || $terms["validdays"] < 1 || $terms["validdays"] > 3650
                || !in_array($terms["reusable"], [0, 1], true) || !in_array($terms["status"], [0, 1], true)) {
            throw new moodle_exception("commercial_invalid", "koperedashboard_corporate");
        }
        money::total($terms["unitminor"], $terms["maxquantity"]);
        return (new member_service())->locked(function() use ($companyid, $catalogid, $terms, $revision) {
            global $DB;
            $access = new access();
            $access->require_operation($companyid, "manageoffers");
            $access->course($companyid, $catalogid, (bool)$terms["status"]);
            $old = (new commercial_repository())->offer($companyid, $catalogid, "manageoffers");
            if ((int)($old->revision ?? 0) !== $revision) {
                throw new moodle_exception("commercial_changed", "koperedashboard_corporate");
            }
            $record = (object)($terms + ["companyid" => $companyid, "catalogid" => $catalogid,
                "revision" => $revision + 1, "timemodified" => time()]);
            if ($old) {
                $record->id = $old->id;
                $DB->update_record("koperedashboard_corp_offer", $record);
                $id = (int)$old->id;
            } else {
                $record->timecreated = time();
                $id = (int)$DB->insert_record("koperedashboard_corp_offer", $record);
            }
            $this->record_event($companyid, "offer_changed", $id);
            return $id;
        });
    }

    /**
     * Create an explicitly non-payable request from server-side current offer terms.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue.
     * @param int $quantity Quantity.
     * @param int $revision Expected offer revision.
     * @param string $requestkey One-time form identifier.
     * @return int
     */
    public function request(int $companyid, int $catalogid, int $quantity, int $revision, string $requestkey): int {
        (new access())->require_operation($companyid, "purchaselicenses");
        if (!preg_match("/^[a-f0-9]{64}$/D", $requestkey)) {
            throw new moodle_exception("commercial_invalid", "koperedashboard_corporate");
        }
        return (new member_service())->locked(function() use ($companyid, $catalogid, $quantity, $revision, $requestkey) {
            global $DB, $USER;
            $access = new access();
            $access->require_operation($companyid, "purchaselicenses");
            $access->course($companyid, $catalogid, true);
            // Scope the stored key to the actual buyer and company, avoiding a foreign-key oracle.
            $key = hash("sha256", $companyid . ":" . $USER->id . ":" . $requestkey);
            $old = $DB->get_record("koperedashboard_corp_order", ["requestkey" => $key]);
            if ($old) {
                if ((int)$old->companyid !== $companyid || (int)$old->userid !== (int)$USER->id
                        || (int)$old->catalogid !== $catalogid || (int)$old->quantity !== $quantity
                        || (int)$old->offerrevision !== $revision) {
                    throw new moodle_exception("commercial_changed", "koperedashboard_corporate");
                }
                return (int)$old->id;
            }
            $offer = (new commercial_repository())->offer($companyid, $catalogid, "purchaselicenses");
            if (!$offer || (int)$offer->revision !== $revision || $offer->currency !== "BRL"
                    || $quantity < (int)$offer->minquantity || $quantity > (int)$offer->maxquantity) {
                throw new moodle_exception("commercial_changed", "koperedashboard_corporate");
            }
            $total = money::total((int)$offer->unitminor, $quantity);
            // Avoid accumulating multiple identical open purchase requests, even across browser tabs.
            $same = $DB->record_exists_select("koperedashboard_corp_order",
                "companyid = :companyid AND catalogid = :catalogid AND userid = :userid
                    AND offerrevision = :revision AND quantity = :quantity AND status IN (0, 2, 5, 7)",
                ["companyid" => $companyid, "catalogid" => $catalogid, "userid" => $USER->id,
                    "revision" => $revision, "quantity" => $quantity]);
            if ($same) {
                // Reject rather than map a different idempotency key to an existing row.
                throw new moodle_exception("commercial_duplicate", "koperedashboard_corporate");
            }
            if ($DB->count_records_select("koperedashboard_corp_order",
                    "companyid = :companyid AND userid = :userid AND status IN (0, 2, 5, 7)",
                    ["companyid" => $companyid, "userid" => $USER->id]) >= 50) {
                throw new moodle_exception("commercial_limit", "koperedashboard_corporate");
            }
            $id = (int)$DB->insert_record("koperedashboard_corp_order", (object)[
                "companyid" => $companyid, "catalogid" => $catalogid, "offerid" => $offer->id,
                "userid" => $USER->id, "requestkey" => $key, "offerrevision" => $revision,
                "currency" => $offer->currency, "unitminor" => $offer->unitminor, "quantity" => $quantity,
                "totalminor" => $total, "validdays" => $offer->validdays, "reusable" => $offer->reusable,
                "status" => self::BLOCKED, "timecreated" => time(), "timemodified" => time(),
            ]);
            $this->record_event($companyid, "request_created", $id);
            return $id;
        });
    }

    /**
     * Cancel an unpaid local request, never touching licences or academic records.
     *
     * @param int $companyid Company.
     * @param int $orderid Request.
     */
    public function cancel(int $companyid, int $orderid): void {
        (new access())->require_operation($companyid, "purchaselicenses");
        (new member_service())->locked(function() use ($companyid, $orderid) {
            global $DB;
            $order = (new commercial_repository())->order($companyid, $orderid, "purchaselicenses");
            if ((int)$order->status === self::CANCELLED) {
                return;
            }
            if ((int)$order->status !== self::BLOCKED) {
                throw new moodle_exception("commercial_changed", "koperedashboard_corporate");
            }
            $DB->update_record("koperedashboard_corp_order",
                (object)["id" => $orderid, "status" => self::CANCELLED, "timemodified" => time()]);
            $this->record_event($companyid, "request_cancelled", $orderid);
        });
    }

    /**
     * Record minimal commercial audit metadata and native events.
     *
     * @param int $companyid Company.
     * @param string $action Action.
     * @param int $id Record.
     */
    private function record_event(int $companyid, string $action, int $id): void {
        $table = $action === "offer_changed" ? "koperedashboard_corp_offer" : "koperedashboard_corp_order";
        manager::log("koperedashboard_corporate", $action, $table, $id, "", context_system::instance()->id,
            ["companyid" => $companyid]);
        \koperedashboard_corporate\event\commercial_changed::create([
            "context" => context_system::instance(), "other" => ["companyid" => $companyid, "action" => $action],
        ])->trigger();
    }
}
