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
 * Transactional corporate enrolment workflow.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use context_system;
use koperedashboard_corporate\repository\enrolment_repository;
use local_kopere_dashboard\audit\manager as audit_manager;
use moodle_exception;
use stdClass;

/**
 * Plan and confirm scoped enrolment operations with a shared lock.
 */
final class enrolment_service {
    /**
     * Build a deterministic plan without writing any records.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue.
     * @param int $classid Target class (zero for suspension).
     * @param array $userids Selected users.
     * @param string $action Enrol, transfer, suspend or repair.
     * @return array
     */
    public function plan(int $companyid, int $catalogid, int $classid, array $userids, string $action): array {
        global $DB;
        if (!in_array($action, ["enrol", "transfer", "suspend", "repair"], true)
                || !$userids || count($userids) > 100) {
            throw new moodle_exception("invalidfield", "koperedashboard_corporate");
        }
        foreach ($userids as $userid) {
            if (!is_int($userid) || $userid <= 0) {
                throw new moodle_exception("invalidfield", "koperedashboard_corporate");
            }
        }
        $userids = array_values(array_unique($userids));
        sort($userids);
        $repo = new enrolment_repository();
        $catalog = $repo->catalog($companyid, $catalogid);
        $courseid = (int)$catalog->id;
        $native = new enrolment_instance();
        $native->require_native($courseid);
        $groups = new enrolment_group();
        $target = null;
        if (in_array($action, ["enrol", "transfer"], true)) {
            $target = $repo->class_record($companyid, $catalogid, $classid);
            if (!$catalog->companystatus || !$catalog->catalogstatus || !$target->status
                    || ($target->timeend && time() >= $target->timeend)) {
                throw new moodle_exception("accessdenied", "koperedashboard_corporate");
            }
            $groups->require_group($target, $courseid);
        }
        if ($action === "repair" && (!$catalog->companystatus || !$catalog->catalogstatus)) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $mapping = $DB->get_record("koperedashboard_corp_enrolinst", ["companyid" => $companyid, "catalogid" => $catalogid]);
        $instance = $mapping ? $native->checked($mapping, $courseid) : null;
        $items = [];
        $needed = 0;
        $additional = 0;
        foreach ($userids as $userid) {
            if ($action !== "suspend") {
                $repo->require_member($companyid, $userid);
            }
            $binding = $repo->binding($companyid, $catalogid, $userid);
            $item = $this->plan_item($binding, $userid, $action, $target, $mapping, $instance, $courseid);
            $items[] = $item;
            $needed += (int)($item["operation"] === "allocate");
            $additional += (int)in_array($item["operation"], ["allocate", "resume", "transfer"], true);
        }
        if ($target) {
            if ($additional > 0) {
                $groups->require_capacity($target, $additional);
            }
        }
        $lots = $needed ? (new enrolment_allocation())->plan($companyid, $catalogid, $needed, time()) : [];
        foreach ($items as &$item) {
            if ($item["operation"] === "allocate") {
                $item["licenseid"] = array_shift($lots);
            }
        }
        unset($item);
        return [
            "companyid" => $companyid, "catalogid" => $catalogid, "classid" => $classid, "action" => $action,
            "classrevision" => $target ? (int)$target->revision : 0,
            "instanceid" => $mapping ? (int)$mapping->id : 0, "items" => $items,
        ];
    }

    /**
     * Resolve one user's action and reject drift before planning any mutation.
     *
     * @param stdClass|false $binding Existing binding.
     * @param int $userid User.
     * @param string $action Action.
     * @param stdClass|null $target Target class.
     * @param stdClass|false $mapping Instance mapping.
     * @param stdClass|null $instance Native instance.
     * @param int $courseid Course.
     * @return array
     */
    private function plan_item($binding, int $userid, string $action, ?stdClass $target,
            $mapping, ?stdClass $instance, int $courseid): array {
        global $DB;
        $item = ["userid" => $userid, "bindingid" => $binding ? (int)$binding->id : 0,
            "revision" => $binding ? (int)$binding->revision : 0, "operation" => "none", "licenseid" => 0];
        $groups = new enrolment_group();
        if (!$binding) {
            if ($action !== "enrol" || !$target || ($instance && $DB->record_exists("user_enrolments",
                    ["enrolid" => $instance->id, "userid" => $userid]))) {
                throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
            }
            $item["operation"] = "allocate";
        } else {
            if (!$mapping || !$instance) {
                throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
            }
            (new enrolment_instance())->user_record($binding, $mapping, $instance);
            $source = (new enrolment_repository())->class_record(
                (int)$binding->companyid, (int)$binding->catalogid, (int)$binding->classid);
            $groups->require_group($source, $courseid);
            [$allocation, $lot] = (new enrolment_allocation())->owned($binding);
            $item["licenseid"] = (int)$lot->id;
            if ($binding->status) {
                if ((int)$allocation->status !== license_terms::COMMITTED) {
                    throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
                }
                if ($action !== "suspend" && !(new enrolment_allocation())->valid($lot)) {
                    throw new moodle_exception("corporateenrolcapacity", "koperedashboard_corporate");
                }
                if ($action === "repair" && (!$source->status || ($source->timeend && time() >= $source->timeend))) {
                    throw new moodle_exception("accessdenied", "koperedashboard_corporate");
                }
                $present = $groups->owned($source, $binding, $action !== "repair");
                if ($action === "repair") {
                    if (!$present) {
                        $groups->require_capacity($source, 0);
                    }
                    $item["operation"] = $present ? "none" : "repair";
                } else if ($action === "suspend") {
                    $item["operation"] = "suspend";
                } else if ((int)$source->id !== (int)$target->id) {
                    if ($action !== "transfer") {
                        throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
                    }
                    $item["operation"] = "transfer";
                }
            } else {
                if ($groups->owned($source, $binding, false)) {
                    throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
                }
                if ($action === "enrol") {
                    if (!$lot->reusable && (int)$allocation->status === license_terms::CONSUMED) {
                        if (!(new enrolment_allocation())->valid($lot)) {
                            throw new moodle_exception("corporateenrolcapacity", "koperedashboard_corporate");
                        }
                        $item["operation"] = "resume";
                    } else if ($lot->reusable && (int)$allocation->status === license_terms::RELEASED) {
                        $item["operation"] = "allocate";
                    } else {
                        throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
                    }
                } else if ($action !== "suspend") {
                    throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
                }
            }
        }
        if ($target && in_array($item["operation"], ["allocate", "resume", "transfer"], true)
                && $DB->record_exists("groups_members", ["groupid" => $target->groupid, "userid" => $userid])) {
            throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
        }
        return $item;
    }

    /**
     * Confirm an exact plan under the same lock used by all corporate mutations.
     *
     * @param array $preview Previously approved server-side plan.
     */
    public function confirm(array $preview): void {
        (new member_service())->locked(function() use ($preview) {
            $current = $this->plan($preview["companyid"], $preview["catalogid"], $preview["classid"],
                array_column($preview["items"], "userid"), $preview["action"]);
            if ($current !== $preview) {
                throw new moodle_exception("previewchanged", "koperedashboard_corporate");
            }
            foreach ($current["items"] as $item) {
                if ($item["operation"] !== "none") {
                    (new enrolment_writer())->apply($current, $item);
                }
            }
        });
    }

    /**
     * Record a corporate operation, without copying personal fields to central audit.
     *
     * @param stdClass $binding Binding.
     * @param string $action Operation.
     */
    public static function audit(stdClass $binding, string $action): void {
        $context = context_system::instance();
        \koperedashboard_corporate\event\enrolment_changed::create([
            "context" => $context, "objectid" => $binding->id, "relateduserid" => $binding->userid,
            "other" => ["companyid" => $binding->companyid, "action" => $action],
        ])->trigger();
        audit_manager::log("koperedashboard_corporate", "enrolment_" . $action, "koperedashboard_corp_enrol",
            $binding->id, "", $context->id, ["companyid" => $binding->companyid]);
    }
}
