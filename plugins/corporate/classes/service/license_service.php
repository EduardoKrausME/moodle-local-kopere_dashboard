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
 * Atomic administrative licence changes.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\repository\license_repository;
use moodle_exception;
use stdClass;

/**
 * Manage commercial lots without creating allocations or academic enrolments.
 */
final class license_service {
    /**
     * Require global contractual administration.
     *
     * @param int $companyid Company identifier.
     */
    public function require_admin(int $companyid): void {
        $access = new company_access();
        $access->require_permission($companyid, "managelicenses");
        if (!$access->is_global_manager()) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
    }

    /**
     * Persist a lot using a unique request key and optimistic revision.
     *
     * @param int $companyid Company identifier.
     * @param int $catalogid Catalogue row.
     * @param int $id Existing lot or zero.
     * @param stdClass $data Submitted terms.
     * @param string $requestkey Random idempotency key.
     * @param int $revision Expected revision, zero for creation.
     * @return int
     */
    public function save(int $companyid, int $catalogid, int $id, stdClass $data, string $requestkey, int $revision): int {
        $this->require_admin($companyid);
        if (!preg_match("/^[a-f0-9]{64}$/D", $requestkey) || $id < 0 || $revision < 0) {
            throw new moodle_exception("invalidfield", "koperedashboard_corporate");
        }
        $terms = license_terms::normalize($data);
        $fingerprint = hash("sha256", json_encode([$catalogid, $id, $revision, $terms], JSON_THROW_ON_ERROR));
        // Share the lock with catalogue, company, grant and membership writes.
        return (new member_service())->locked(function() use ($companyid, $catalogid, $id, $terms,
                $requestkey, $revision, $fingerprint) {
            $this->require_admin($companyid);
            return $this->persist($companyid, $catalogid, $id, $terms, $requestkey, $revision, $fingerprint);
        });
    }

    /**
     * Revalidate and apply one operation within the lock and transaction.
     *
     * @param int $companyid Company identifier.
     * @param int $catalogid Catalogue row.
     * @param int $id Lot identifier.
     * @param array $terms Validated terms.
     * @param string $requestkey Idempotency key.
     * @param int $revision Expected revision.
     * @param string $fingerprint Request digest.
     * @return int
     */
    private function persist(int $companyid, int $catalogid, int $id, array $terms,
            string $requestkey, int $revision, string $fingerprint): int {
        global $DB;
        $repository = new license_repository();
        $catalog = $repository->catalog($companyid, $catalogid);
        $prior = $DB->get_record("koperedashboard_corp_ledger", ["companyid" => $companyid, "requestkey" => $requestkey]);
        if ($prior) {
            if (!hash_equals($prior->fingerprint, $fingerprint)) {
                throw new moodle_exception("licenseconflict", "koperedashboard_corporate");
            }
            $repository->get($companyid, (int)$prior->licenseid);
            return (int)$prior->licenseid;
        }
        if (!$catalog->companystatus || (!$catalog->catalogstatus && $terms["status"])) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $before = null;
        $record = (object)$terms;
        if ($id) {
            $before = $repository->get($companyid, $id);
            if ($DB->record_exists("koperedashboard_corp_order", ["licenseid" => $id])) {
                throw new moodle_exception("commercial_lotlocked", "koperedashboard_corporate");
            }
            if ((int)$before->catalogid !== $catalogid || (int)$before->revision !== $revision) {
                throw new moodle_exception("licenseconflict", "koperedashboard_corporate");
            }
            $this->validate_capacity($before, $record);
        } else if ($revision !== 0 || !$catalog->catalogstatus) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $record->companyid = $companyid;
        $record->catalogid = $catalogid;
        $record->revision = $revision + 1;
        $record->timemodified = time();
        if ($before) {
            $record->id = $id;
            $DB->update_record("koperedashboard_corp_license", $record);
        } else {
            $record->timecreated = time();
            $id = (int)$DB->insert_record("koperedashboard_corp_license", $record);
        }
        (new license_history())->record($companyid, $id, $requestkey, $fingerprint, $before, $record);
        return $id;
    }

    /**
     * Protect committed capacity and historical reuse policy.
     *
     * @param stdClass $before Previous lot.
     * @param stdClass $after Proposed terms.
     */
    private function validate_capacity(stdClass $before, stdClass $after): void {
        global $DB;
        $conditions = ["licenseid" => $before->id];
        if ((int)$before->reusable !== (int)$after->reusable
                && $DB->record_exists("koperedashboard_corp_alloc", $conditions)) {
            throw new moodle_exception("licensepolicylocked", "koperedashboard_corporate");
        }
        $allocations = $DB->get_recordset("koperedashboard_corp_alloc", $conditions, "", "id,units,status");
        try {
            $balance = license_terms::availability($after, $allocations, time(), true);
        } finally {
            $allocations->close();
        }
        if ($balance["overcommitted"]) {
            throw new moodle_exception("licensecapacity", "koperedashboard_corporate");
        }
    }
}
