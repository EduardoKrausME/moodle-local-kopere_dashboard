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
 * Bounded corporate settlement reconciliation.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\task;

/**
 * Reconcile eligible orders without impersonation or academic writes.
 */
final class reconcile_commercial extends \core\task\scheduled_task {
    /**
     * Localized task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string("taskreconcilecommercial", "koperedashboard_corporate");
    }

    /**
     * Process a bounded page of orders, including granted lots for refund detection.
     */
    public function execute() {
        global $DB;
        if (!(new \koperedashboard_corporate\commercial\kopere_pay_provider())->compatible()) {
            return;
        }
        $orders = $DB->get_records_select("koperedashboard_corp_order",
            "(status IN (2, 3, 5, 6, 7) OR (status = 1 AND lastcheck > 0)) AND lastcheck < :cutoff", ["cutoff" => time() - 600],
            "lastcheck ASC, id ASC", "id", 0, 10);
        foreach ($orders as $order) {
            try {
                (new \koperedashboard_corporate\service\payment_service())->reconcile((int)$order->id);
            } catch (\Throwable $exception) {
                $DB->set_field("koperedashboard_corp_order", "lastcheck", time(), ["id" => $order->id]);
                mtrace("Corporate commercial reconciliation requires review.");
            }
        }
    }
}
