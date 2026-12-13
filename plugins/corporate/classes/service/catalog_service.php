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
 * Corporate course catalogue mutations.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use context_system;
use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\repository\catalog_repository;
use local_kopere_dashboard\audit\manager as audit_manager;
use moodle_exception;

/**
 * Manage only catalogue links; never mutate academic records.
 */
final class catalog_service {
    /**
     * Set the state of one or more course links atomically.
     *
     * @param int $companyid Company identifier.
     * @param array $courseids Course identifiers.
     * @param bool $active Desired link state.
     */
    public function set_active(int $companyid, array $courseids, bool $active): void {
        global $DB;
        $access = new company_access();
        $access->require_permission($companyid, "managecatalog");
        if (!$courseids || count($courseids) > 100) {
            throw new moodle_exception("invalidfield", "koperedashboard_corporate");
        }
        foreach ($courseids as $courseid) {
            if (!is_int($courseid) || $courseid <= 0 || $courseid === SITEID) {
                throw new moodle_exception("invalidfield", "koperedashboard_corporate");
            }
        }
        $courseids = array_values(array_unique($courseids));
        $lock = \core\lock\lock_config::get_lock_factory("koperedashboard_corporate")->get_lock("companies", 10);
        if (!$lock) {
            throw new moodle_exception("operationbusy", "koperedashboard_corporate");
        }
        try {
            $access->require_permission($companyid, "managecatalog");
            if (!$DB->record_exists("koperedashboard_corp_company", ["id" => $companyid, "status" => 1])) {
                throw new moodle_exception("accessdenied", "koperedashboard_corporate");
            }
            $transaction = $DB->start_delegated_transaction();
            try {
                foreach ($courseids as $courseid) {
                    $this->apply($companyid, $courseid, $active, $access);
                }
                $transaction->allow_commit();
            } catch (\Throwable $exception) {
                $transaction->rollback($exception);
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Validate native course visibility and mutate a single scoped link.
     *
     * @param int $companyid Company identifier.
     * @param int $courseid Native course identifier.
     * @param bool $active Desired state.
     * @param company_access $access Current actor authorization.
     */
    private function apply(int $companyid, int $courseid, bool $active, company_access $access): void {
        global $DB;
        $conditions = ["companyid" => $companyid, "courseid" => $courseid];
        $link = $DB->get_record("koperedashboard_corp_course", $conditions);
        if (!$link && (!$active || !$access->is_global_manager())) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $course = $DB->get_record("course", ["id" => $courseid], "id,category,visible");
        if (!$course || !(new catalog_repository())->visible($course)) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        if ($link && (int)$link->status === (int)$active) {
            return;
        }
        $now = time();
        if (!$link) {
            $id = $DB->insert_record("koperedashboard_corp_course", (object)($conditions + [
                "status" => 1, "timecreated" => $now, "timemodified" => $now,
            ]));
            $action = "associated";
        } else {
            $id = $link->id;
            $DB->update_record("koperedashboard_corp_course", (object)[
                "id" => $id, "status" => (int)$active, "timemodified" => $now,
            ]);
            $action = $active ? "activated" : "deactivated";
        }
        $this->audit($companyid, $courseid, (int)$id, $action);
    }

    /**
     * Record native events and central audit metadata.
     *
     * @param int $companyid Company identifier.
     * @param int $courseid Course identifier.
     * @param int $linkid Catalogue identifier.
     * @param string $action Action key.
     */
    private function audit(int $companyid, int $courseid, int $linkid, string $action): void {
        $context = context_system::instance();
        $events = [
            "associated" => \koperedashboard_corporate\event\catalog_associated::class,
            "activated" => \koperedashboard_corporate\event\catalog_activated::class,
            "deactivated" => \koperedashboard_corporate\event\catalog_deactivated::class,
        ];
        $events[$action]::create([
            "context" => $context, "objectid" => $linkid,
            "other" => ["companyid" => $companyid, "courseid" => $courseid],
        ])->trigger();
        audit_manager::log("koperedashboard_corporate", "catalog_" . $action, "koperedashboard_corp_course",
            $linkid, "", $context->id, ["companyid" => $companyid, "courseid" => $courseid]);
    }
}
