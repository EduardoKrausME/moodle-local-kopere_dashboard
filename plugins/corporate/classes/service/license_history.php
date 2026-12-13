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
 * Immutable licence movement history.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use context_system;
use local_kopere_dashboard\audit\manager as audit_manager;
use stdClass;

/**
 * Store administrative before/after terms and record a native event.
 */
final class license_history {
    /**
     * Record a successful administrative mutation within its transaction.
     *
     * @param int $companyid Company identifier.
     * @param int $id Lot identifier.
     * @param string $requestkey Unique operation key.
     * @param string $fingerprint Request digest.
     * @param stdClass|null $before Previous record.
     * @param stdClass $after New record.
     */
    public function record(int $companyid, int $id, string $requestkey, string $fingerprint,
            ?stdClass $before, stdClass $after): void {
        global $DB;
        $action = !$before ? "created" : "updated";
        if ($before && (int)$before->status !== (int)$after->status) {
            $action = $after->status ? "activated" : "deactivated";
        }
        $oldterms = $before ? license_terms::normalize($before) : null;
        $newterms = license_terms::normalize($after);
        $DB->insert_record("koperedashboard_corp_ledger", (object)[
            "companyid" => $companyid, "licenseid" => $id, "requestkey" => $requestkey,
            "fingerprint" => $fingerprint, "action" => $action,
            "beforedata" => json_encode($oldterms, JSON_THROW_ON_ERROR),
            "afterdata" => json_encode($newterms, JSON_THROW_ON_ERROR), "timecreated" => time(),
        ]);
        $context = context_system::instance();
        \koperedashboard_corporate\event\license_changed::create([
            "context" => $context, "objectid" => $id,
            "other" => ["companyid" => $companyid, "action" => $action],
        ])->trigger();
        audit_manager::log("koperedashboard_corporate", "license_" . $action, "koperedashboard_corp_license",
            $id, "", $context->id, ["companyid" => $companyid, "before" => $oldterms, "after" => $newterms]);
    }
}
