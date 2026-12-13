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
 * Allocation selection and immutable movement accounting.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use moodle_exception;
use stdClass;

/**
 * Allocation writes are called only under the shared corporate lock.
 */
final class enrolment_allocation {
    /**
     * Plan available lot IDs ordered by earliest expiry, then lot ID.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue.
     * @param int $count Required units.
     * @param int $now Current timestamp.
     * @return array
     */
    public function plan(int $companyid, int $catalogid, int $count, int $now): array {
        global $DB;
        $lots = $DB->get_records("koperedashboard_corp_license", ["companyid" => $companyid, "catalogid" => $catalogid]);
        usort($lots, static function($a, $b) {
            return [(int)$a->validuntil ?: PHP_INT_MAX, (int)$a->id] <=> [(int)$b->validuntil ?: PHP_INT_MAX, (int)$b->id];
        });
        $plan = [];
        foreach ($lots as $lot) {
            $rows = $DB->get_recordset("koperedashboard_corp_alloc", ["licenseid" => $lot->id], "", "id,units,status");
            try {
                $balance = license_terms::availability($lot, $rows, $now, true);
            } finally {
                $rows->close();
            }
            if (!$balance["valid"] || $balance["overcommitted"]) {
                continue;
            }
            $take = $balance["unlimited"] ? $count : min($count, $balance["available"]);
            for ($i = 0; $i < $take; $i++) {
                $plan[] = (int)$lot->id;
            }
            $count -= $take;
            if (!$count) {
                return $plan;
            }
        }
        if ($count) {
            throw new moodle_exception("corporateenrolcapacity", "koperedashboard_corporate");
        }
        return $plan;
    }

    /**
     * Persist one allocated unit and movement.
     *
     * @param int $companyid Company.
     * @param int $licenseid Lot.
     * @param int $userid User.
     * @return int
     */
    public function allocate(int $companyid, int $licenseid, int $userid): int {
        global $DB;
        $lot = $DB->get_record("koperedashboard_corp_license", ["id" => $licenseid, "companyid" => $companyid], "*", MUST_EXIST);
        $rows = $DB->get_recordset("koperedashboard_corp_alloc", ["licenseid" => $licenseid], "", "id,units,status");
        try {
            $balance = license_terms::availability($lot, $rows, time(), true);
        } finally {
            $rows->close();
        }
        if (!$balance["valid"] || $balance["overcommitted"] || (!$balance["unlimited"] && $balance["available"] < 1)) {
            throw new moodle_exception("corporateenrolcapacity", "koperedashboard_corporate");
        }
        $id = (int)$DB->insert_record("koperedashboard_corp_alloc", (object)[
            "licenseid" => $licenseid, "userid" => $userid, "requestkey" => bin2hex(random_bytes(32)),
            "units" => 1, "status" => license_terms::COMMITTED, "timecreated" => time(), "timemodified" => time(),
        ]);
        $this->movement($lot, "allocated", null, license_terms::COMMITTED);
        return $id;
    }

    /**
     * Resolve a binding's allocation and commercial terms.
     *
     * @param stdClass $binding Binding.
     * @return array
     */
    public function owned(stdClass $binding): array {
        global $DB;
        $allocation = $DB->get_record("koperedashboard_corp_alloc", ["id" => $binding->allocid, "userid" => $binding->userid]);
        $lot = $allocation ? $DB->get_record("koperedashboard_corp_license", [
            "id" => $allocation->licenseid, "companyid" => $binding->companyid, "catalogid" => $binding->catalogid,
        ]) : false;
        if (!$lot || (int)$allocation->units !== 1
                || $DB->count_records("koperedashboard_corp_enrol", ["allocid" => $binding->allocid]) !== 1) {
            throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
        }
        return [$allocation, $lot];
    }

    /**
     * Change allocation status, retaining non-reusable consumption.
     *
     * @param stdClass $binding Binding.
     * @param bool $resume Reactivating the same non-reusable unit.
     */
    public function change(stdClass $binding, bool $resume): void {
        global $DB;
        [$allocation, $lot] = $this->owned($binding);
        $expected = $resume ? license_terms::CONSUMED : license_terms::COMMITTED;
        if ((int)$allocation->status !== $expected || ($resume && ($lot->reusable || !$this->valid($lot)))) {
            throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
        }
        $status = $resume ? license_terms::COMMITTED : ($lot->reusable ? license_terms::RELEASED : license_terms::CONSUMED);
        $DB->update_record("koperedashboard_corp_alloc",
            (object)["id" => $allocation->id, "status" => $status, "timemodified" => time()]);
        $this->movement($lot, $resume ? "resumed" : ($lot->reusable ? "released" : "consumed"), $expected, $status);
    }

    /**
     * Check lot validity without changing existing academic access.
     *
     * @param stdClass $lot Lot.
     * @return bool
     */
    public function valid(stdClass $lot): bool {
        return license_terms::availability($lot, [], time(), true)["valid"];
    }

    /**
     * Store non-personal movement snapshots alongside administrative ledger entries.
     *
     * @param stdClass $lot Lot.
     * @param string $action Movement.
     * @param int|null $before Old status.
     * @param int $after New status.
     */
    private function movement(stdClass $lot, string $action, ?int $before, int $after): void {
        global $DB;
        $key = bin2hex(random_bytes(32));
        $terms = license_terms::normalize($lot);
        $DB->insert_record("koperedashboard_corp_ledger", (object)[
            "companyid" => $lot->companyid, "licenseid" => $lot->id, "requestkey" => $key,
            "fingerprint" => hash("sha256", $key), "action" => $action,
            "beforedata" => json_encode($terms + ["allocationstatus" => $before], JSON_THROW_ON_ERROR),
            "afterdata" => json_encode($terms + ["allocationstatus" => $after], JSON_THROW_ON_ERROR),
            "timecreated" => time(),
        ]);
    }
}
