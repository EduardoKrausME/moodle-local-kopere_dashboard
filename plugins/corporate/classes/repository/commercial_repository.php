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
 * Scoped commercial reads.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\repository;

use koperedashboard_corporate\commercial\access;
use moodle_exception;
use stdClass;

/**
 * Read commercial records only after scope and native visibility checks.
 */
final class commercial_repository {
    /**
     * Read one offer, or null if no offer exists on the authorized link.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue link.
     * @param string $operation Required operation.
     * @return stdClass|null
     */
    public function offer(int $companyid, int $catalogid, string $operation): ?stdClass {
        global $DB;
        $access = new access();
        $access->require_operation($companyid, $operation);
        $access->course($companyid, $catalogid, $operation === "purchaselicenses");
        $conditions = ["companyid" => $companyid, "catalogid" => $catalogid];
        if ($operation === "purchaselicenses") {
            $conditions["status"] = 1;
        }
        return $DB->get_record("koperedashboard_corp_offer", $conditions) ?: null;
    }

    /**
     * Read an exact authorized purchase request.
     *
     * @param int $companyid Company.
     * @param int $orderid Order.
     * @param string $operation Operation.
     * @return stdClass
     */
    public function order(int $companyid, int $orderid, string $operation = "vieworders"): stdClass {
        global $DB, $USER;
        $access = new access();
        $access->require_operation($companyid, $operation);
        $record = $DB->get_record("koperedashboard_corp_order", ["id" => $orderid, "companyid" => $companyid]);
        if (!$record || ($operation === "purchaselicenses" && (int)$record->userid !== (int)$USER->id)) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $access->course($companyid, (int)$record->catalogid);
        return $record;
    }

    /**
     * Filter and paginate after authorization, never count hidden courses.
     *
     * @param int $companyid Company.
     * @param string $kind Catalogue or requests.
     * @param string $query Search.
     * @param int $status Status filter or -1.
     * @param int $offset Offset.
     * @return array
     */
    public function page(int $companyid, string $kind, string $query, int $status, int $offset): array {
        global $DB, $USER;
        $access = new access();
        if (!in_array($kind, ["offers", "orders"], true)
                || !in_array($status, $kind === "orders" ? range(-1, 7) : [-1, 0, 1], true)) {
            throw new moodle_exception("commercial_invalid", "koperedashboard_corporate");
        }
        $orders = $kind === "orders";
        $ownorders = $orders && !$access->allowed($companyid, "vieworders");
        $manage = $access->allowed($companyid, "manageoffers");
        if ($orders) {
            $access->require_operation($companyid, $ownorders ? "purchaselicenses" : "vieworders");
        } else if (!$manage) {
            $access->require_operation($companyid, "purchaselicenses");
        }
        $params = ["companyid" => $companyid];
        $sql = $orders
            ? "SELECT o.*, c.fullname FROM {koperedashboard_corp_order} o
                JOIN {koperedashboard_corp_course} l ON l.id = o.catalogid AND l.companyid = o.companyid
                JOIN {course} c ON c.id = l.courseid WHERE o.companyid = :companyid"
            : "SELECT l.id AS catalogid, c.fullname, o.id, o.unitminor, o.currency, o.status, o.minquantity,
                o.maxquantity, o.validdays, o.reusable, o.revision
                FROM {koperedashboard_corp_course} l JOIN {course} c ON c.id = l.courseid
                LEFT JOIN {koperedashboard_corp_offer} o ON o.catalogid = l.id AND o.companyid = l.companyid
                WHERE l.companyid = :companyid";
        if ($ownorders) {
            $sql .= " AND o.userid = :userid";
            $params["userid"] = $USER->id;
        }
        if (!$orders && !$manage) {
            $sql .= " AND l.status = 1 AND o.status = 1";
        }
        if ($query !== "") {
            $sql .= " AND " . $DB->sql_like("c.fullname", ":query", false);
            $params["query"] = "%" . $DB->sql_like_escape($query) . "%";
        }
        if ($status >= 0) {
            $sql .= " AND o.status = :status";
            $params["status"] = $status;
        }
        $sql .= $orders ? " ORDER BY o.id DESC" : " ORDER BY c.fullname, l.id";
        $records = $DB->get_recordset_sql($sql, $params);
        $result = ["total" => 0, "rows" => []];
        try {
            foreach ($records as $record) {
                try {
                    $access->course($companyid, (int)$record->catalogid, !$orders && !$manage);
                } catch (moodle_exception $exception) {
                    continue;
                }
                if ($result["total"] >= $offset && count($result["rows"]) < 25) {
                    $result["rows"][] = $record;
                }
                $result["total"]++;
            }
        } finally {
            $records->close();
        }
        return $result;
    }
}
