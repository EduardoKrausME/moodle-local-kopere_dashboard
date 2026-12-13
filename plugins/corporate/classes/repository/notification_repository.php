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
 * Minimal notification reservations and configuration persistence.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\repository;

use koperedashboard_corporate\access\company_access;
use stdClass;

/**
 * Store minimal delivery states, not message bodies or academic information.
 */
final class notification_repository {
    /** Reserved before contacting the message API. */
    public const RESERVED = 0;
    /** Accepted by the message API, not proof of final delivery. */
    public const ACCEPTED = 1;
    /** Outcome unknown; never retry the same occurrence automatically. */
    public const UNCERTAIN = 2;
    /** Message API returned false. */
    public const DECLINED = 3;

    /**
     * Read company rule configurations.
     *
     * @param int $companyid Company.
     * @return array
     */
    public function configurations(int $companyid): array {
        global $DB;
        (new company_access())->require_permission($companyid, "managenotifications");
        $access = new company_access();
        $records = $DB->get_records("koperedashboard_corp_notify", ["companyid" => $companyid], "rulekey ASC");
        return array_filter($records, static function($record) use ($access, $companyid) {
            $definition = \koperedashboard_corporate\notification\rules::DEFINITIONS[$record->rulekey] ?? null;
            return $definition && $access->can_manage($companyid, $definition[0]);
        });
    }

    /**
     * Read only the authenticated recipient's history within the company.
     *
     * @param int $companyid Company.
     * @param int $offset Offset.
     * @return array
     */
    public function history(int $companyid, int $offset): array {
        global $DB, $USER;
        (new company_access())->require_permission($companyid, "managenotifications");
        $keys = [];
        foreach (\koperedashboard_corporate\notification\rules::DEFINITIONS as $key => $definition) {
            if ((new company_access())->can_manage($companyid, $definition[0])) {
                $keys[] = $key;
            }
        }
        if (!$keys) {
            return ["total" => 0, "records" => []];
        }
        [$in, $ruleparams] = $DB->get_in_or_equal($keys, SQL_PARAMS_NAMED, "rulekey");
        $sql = " FROM {koperedashboard_corp_notice} n JOIN {koperedashboard_corp_notify} r
            ON r.id = n.notifyid AND r.companyid = n.companyid
            WHERE n.companyid = :companyid AND n.userid = :userid AND r.rulekey " . $in;
        $params = $ruleparams + ["companyid" => $companyid, "userid" => $USER->id];
        return ["total" => $DB->count_records_sql("SELECT COUNT(1)" . $sql, $params),
            "records" => $DB->get_records_sql("SELECT n.id, r.rulekey, n.status, n.timecreated, n.timemodified"
                . $sql . " ORDER BY n.timecreated DESC, n.id DESC", $params, max(0, $offset), 25)];
    }

    /**
     * Reserve a unique occurrence under the shared corporate lock before attempting delivery.
     *
     * @param stdClass $rule Rule configuration.
     * @param array $notice Candidate.
     * @param int $now Current time.
     * @return int|null New reservation ID or null when duplicate/throttled.
     */
    public function reserve(stdClass $rule, array $notice, int $now): ?int {
        global $DB;
        $userid = (int)$notice["userid"];
        $key = hash("sha256", implode(":", [$rule->companyid, $rule->rulekey, $userid, $notice["occurrence"]]));
        if ($DB->record_exists("koperedashboard_corp_notice", ["dedupkey" => $key])) {
            return null;
        }
        // All corporate companies and rule types share the same rolling per-user daily budget.
        if ($DB->count_records_select("koperedashboard_corp_notice", "userid = :userid AND timecreated > :since",
                ["userid" => $userid, "since" => $now - DAYSECS]) >= 5) {
            return null;
        }
        $recurring = ($notice["audience"] ?? "") === "manager"
            || in_array($rule->rulekey, ["expiring", "expired", "lowcapacity", "inactive", "pending",
                "inconsistent", "summary"], true);
        if ($recurring && $DB->record_exists_select("koperedashboard_corp_notice",
                    "notifyid = :notifyid AND userid = :userid AND timecreated > :since",
                    ["notifyid" => $rule->id, "userid" => $userid, "since" => $now - $rule->intervaldays * DAYSECS])) {
            return null;
        }
        return (int)$DB->insert_record("koperedashboard_corp_notice", (object)[
            "companyid" => $rule->companyid, "notifyid" => $rule->id, "userid" => $userid,
            "dedupkey" => $key, "status" => self::RESERVED, "timecreated" => $now, "timemodified" => $now,
        ]);
    }

    /**
     * Record an outcome only for a still-existing reserved record.
     *
     * @param int $id Reservation.
     * @param int $status Outcome.
     * @param int $now Current time.
     */
    public function outcome(int $id, int $status, int $now): void {
        global $DB;
        $record = $DB->get_record("koperedashboard_corp_notice", ["id" => $id, "status" => self::RESERVED]);
        if ($record) {
            $DB->update_record("koperedashboard_corp_notice",
                (object)["id" => $id, "status" => $status, "timemodified" => $now]);
        }
    }

    /**
     * Mark abandoned reservations uncertain and remove expired local history in bounded batches.
     *
     * @param int $now Current time.
     */
    public function cleanup(int $now): void {
        global $DB;
        $stale = $DB->get_records_select("koperedashboard_corp_notice", "status = :status AND timemodified < :cutoff",
            ["status" => self::RESERVED, "cutoff" => $now - DAYSECS], "id ASC", "id", 0, 1000);
        foreach ($stale as $record) {
            $this->outcome((int)$record->id, self::UNCERTAIN, $now);
        }
        $expired = $DB->get_records_select("koperedashboard_corp_notice", "timecreated < :cutoff",
            ["cutoff" => $now - 180 * DAYSECS], "id ASC", "id", 0, 1000);
        if ($expired) {
            $DB->delete_records_list("koperedashboard_corp_notice", "id", array_keys($expired));
        }
    }
}
