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
 * Transactional corporate class administration.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use context_course;
use context_system;
use koperedashboard_corporate\repository\class_repository;
use local_kopere_dashboard\audit\manager as audit_manager;
use moodle_exception;
use stdClass;

/**
 * Manage class metadata and owned groups without affecting participants or licences.
 */
final class class_service {
    /**
     * Persist class metadata using the shared corporate lock and revision.
     *
     * @param int $companyid Company identifier.
     * @param int $catalogid Catalogue identifier.
     * @param int $id Existing class or zero.
     * @param stdClass $data Submitted metadata.
     * @param int $revision Expected revision.
     * @return int
     */
    public function save(int $companyid, int $catalogid, int $id, stdClass $data, int $revision): int {
        $repository = new class_repository();
        $catalog = $repository->catalog($companyid, $catalogid);
        require_capability("moodle/course:managegroups", context_course::instance($catalog->id));
        $terms = class_terms::normalize($data);
        return (new member_service())->locked(function() use ($companyid, $catalogid, $id, $terms, $revision) {
            return $this->persist($companyid, $catalogid, $id, $terms, $revision);
        });
    }

    /**
     * Persist the authorized class and native group atomically.
     *
     * @param int $companyid Company identifier.
     * @param int $catalogid Catalogue identifier.
     * @param int $id Existing class or zero.
     * @param array $terms Normalized metadata.
     * @param int $revision Expected revision.
     * @return int
     */
    private function persist(int $companyid, int $catalogid, int $id, array $terms, int $revision): int {
        global $DB;
        $repository = new class_repository();
        $catalog = $repository->catalog($companyid, $catalogid);
        $courseid = (int)$catalog->id;
        require_capability("moodle/course:managegroups", context_course::instance($courseid));
        if (!$catalog->companystatus || (!$catalog->catalogstatus && (!$id || $terms["status"]))) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $groups = new class_group();
        $record = (object)($terms + ["companyid" => $companyid, "catalogid" => $catalogid]);
        $conditions = ["companyid" => $companyid, "catalogid" => $catalogid, "idnumber" => $record->idnumber];
        $duplicate = $DB->get_record("koperedashboard_corp_class", $conditions);
        $before = $id ? $repository->get($companyid, $id) : null;
        if ($before && ((int)$before->catalogid !== $catalogid || (int)$before->revision !== $revision)) {
            throw new moodle_exception("classrevision", "koperedashboard_corporate");
        }
        if (!$id && $revision !== 0) {
            throw new moodle_exception("classrevision", "koperedashboard_corporate");
        }
        if ($duplicate && (int)$duplicate->id !== $id) {
            if (!$id && class_terms::normalize($duplicate) === $terms && $groups->consistency($duplicate, $courseid) === "ok") {
                return (int)$duplicate->id;
            }
            throw new moodle_exception("classduplicate", "koperedashboard_corporate");
        }
        if ($before && class_terms::normalize($before) === $terms) {
            return $id;
        }
        $record->revision = $revision + 1;
        $record->timemodified = time();
        if ($before) {
            $record->id = $id;
            if ((int)$record->capacity < (int)$before->capacity) {
                $projected = clone $before;
                $projected->capacity = $record->capacity;
                (new enrolment_group())->require_capacity($projected, 0);
            }
            // Missing or conflicting groups can only be administratively deactivated, never adopted or rebuilt.
            if ($groups->consistency($before, $courseid) !== "ok") {
                $oldterms = class_terms::normalize($before);
                $oldterms["status"] = 0;
                if ($terms !== $oldterms) {
                    throw new moodle_exception("classgroupconflict", "koperedashboard_corporate");
                }
            } else {
                $groups->rename($before, $record, $courseid);
            }
            $DB->update_record("koperedashboard_corp_class", $record);
        } else {
            $record->groupmarker = "koperedashboard-corporate-" . bin2hex(random_bytes(24));
            $record->groupid = $groups->create($record, $courseid);
            $record->timecreated = time();
            $id = (int)$DB->insert_record("koperedashboard_corp_class", $record);
        }
        $this->audit($companyid, $id, $before, $terms);
        return $id;
    }

    /**
     * Record the corporate administrative change.
     *
     * @param int $companyid Company identifier.
     * @param int $id Class identifier.
     * @param stdClass|null $before Previous metadata.
     * @param array $terms New metadata.
     */
    private function audit(int $companyid, int $id, ?stdClass $before, array $terms): void {
        $action = !$before ? "created" : "updated";
        if ($before && (int)$before->status !== $terms["status"]) {
            $action = $terms["status"] ? "activated" : "deactivated";
        }
        $context = context_system::instance();
        \koperedashboard_corporate\event\class_changed::create([
            "context" => $context, "objectid" => $id, "other" => ["companyid" => $companyid, "action" => $action],
        ])->trigger();
        // Store field names only; avoid copying free-text descriptions into audit records.
        $changed = $before ? array_keys(array_diff_assoc($terms, class_terms::normalize($before))) : array_keys($terms);
        audit_manager::log("koperedashboard_corporate", "class_" . $action, "koperedashboard_corp_class",
            $id, "", $context->id, ["companyid" => $companyid, "changedfields" => $changed]);
    }
}
