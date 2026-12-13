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
 * Company-scoped licence queries.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\repository;

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\service\license_terms;
use moodle_exception;
use stdClass;

/**
 * Query lot records and their allocation-derived balances.
 */
final class license_repository {
    /**
     * Resolve an authorized catalogue link independently of managecatalog.
     *
     * @param int $companyid Company identifier.
     * @param int $catalogid Catalogue row identifier.
     * @return stdClass
     */
    public function catalog(int $companyid, int $catalogid): stdClass {
        global $DB;
        (new company_access())->require_permission($companyid, "managelicenses");
        $record = $DB->get_record_sql("SELECT c.id, c.category, c.visible, c.fullname,
                l.id AS catalogid, l.status AS catalogstatus, co.status AS companystatus
            FROM {koperedashboard_corp_course} l
            JOIN {koperedashboard_corp_company} co ON co.id = l.companyid
            JOIN {course} c ON c.id = l.courseid
            WHERE l.id = :catalogid AND l.companyid = :companyid",
            ["catalogid" => $catalogid, "companyid" => $companyid]);
        if (!$record || !(new catalog_repository())->visible($record)) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        return $record;
    }

    /**
     * Get an authorized lot.
     *
     * @param int $companyid Company identifier.
     * @param int $id Lot identifier.
     * @return stdClass
     */
    public function get(int $companyid, int $id): stdClass {
        global $DB;
        (new company_access())->require_permission($companyid, "managelicenses");
        $record = $DB->get_record("koperedashboard_corp_license", ["id" => $id, "companyid" => $companyid]);
        if (!$record) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $this->catalog($companyid, (int)$record->catalogid);
        return $record;
    }

    /**
     * Calculate current availability of an authorized lot.
     *
     * @param int $companyid Company identifier.
     * @param int $id Lot identifier.
     * @param int $now Current timestamp.
     * @return array
     */
    public function balance(int $companyid, int $id, int $now): array {
        global $DB;
        $license = $this->get($companyid, $id);
        $catalog = $this->catalog($companyid, (int)$license->catalogid);
        $allocations = $DB->get_recordset("koperedashboard_corp_alloc", ["licenseid" => $id], "", "id,units,status");
        try {
            return license_terms::availability($license, $allocations, $now,
                (bool)$catalog->catalogstatus && (bool)$catalog->companystatus);
        } finally {
            $allocations->close();
        }
    }

    /**
     * List visible company catalogue links for selecting a course.
     *
     * @param int $companyid Company identifier.
     * @param bool $activeonly Whether only active catalogue links are needed.
     * @return array
     */
    public function courses(int $companyid, bool $activeonly = false): array {
        global $DB;
        (new company_access())->require_permission($companyid, "managelicenses");
        $sql = "SELECT l.id AS linkid, c.id, c.fullname, c.category, c.visible
            FROM {koperedashboard_corp_course} l JOIN {course} c ON c.id = l.courseid
            WHERE l.companyid = :companyid";
        if ($activeonly) {
            $sql .= " AND l.status = 1";
        }
        $records = $DB->get_recordset_sql($sql . " ORDER BY c.fullname, l.id", ["companyid" => $companyid]);
        $options = [];
        $repository = new catalog_repository();
        try {
            foreach ($records as $record) {
                if ($repository->visible($record)) {
                    $options[(int)$record->linkid] = format_string($record->fullname, true,
                        ["context" => \context_course::instance($record->id)]);
                }
            }
        } finally {
            $records->close();
        }
        return $options;
    }

    /**
     * Page authorized lots for a visible catalogue link.
     *
     * @param int $companyid Company identifier.
     * @param int $catalogid Catalogue link.
     * @param int $offset Offset.
     * @return array
     */
    public function page(int $companyid, int $catalogid, int $offset): array {
        global $DB;
        $this->catalog($companyid, $catalogid);
        $conditions = ["companyid" => $companyid, "catalogid" => $catalogid];
        return [
            "total" => $DB->count_records("koperedashboard_corp_license", $conditions),
            "records" => $DB->get_records("koperedashboard_corp_license", $conditions, "id DESC", "*", max(0, $offset), 25),
        ];
    }

    /**
     * Page immutable ledger entries after authorizing their lot.
     *
     * @param int $companyid Company identifier.
     * @param int $id Lot identifier.
     * @param int $offset Offset.
     * @return array
     */
    public function history(int $companyid, int $id, int $offset): array {
        global $DB;
        $this->get($companyid, $id);
        $conditions = ["companyid" => $companyid, "licenseid" => $id];
        return [
            "total" => $DB->count_records("koperedashboard_corp_ledger", $conditions),
            "records" => $DB->get_records("koperedashboard_corp_ledger", $conditions, "id DESC",
                "id,action,beforedata,afterdata,timecreated", max(0, $offset), 25),
        ];
    }
}
