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
 * Apply a verified corporate enrolment plan.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use koperedashboard_corporate\repository\enrolment_repository;
use moodle_exception;
use stdClass;

/**
 * Execute verified enrolment transitions under the shared corporate lock.
 */
final class enrolment_writer {
    /**
     * Apply an item under the corporate lock, after rechecking the complete plan.
     *
     * @param array $plan Plan.
     * @param array $item Item.
     */
    public function apply(array $plan, array $item): void {
        global $DB;
        $repo = new enrolment_repository();
        $companyid = $plan["companyid"];
        $catalogid = $plan["catalogid"];
        $userid = $item["userid"];
        $catalog = $repo->catalog($companyid, $catalogid);
        $courseid = (int)$catalog->id;
        $native = new enrolment_instance();
        $mapping = $native->ensure($companyid, $catalogid, $courseid);
        $instance = $native->checked($mapping, $courseid);
        $plugin = enrol_get_plugin("self");
        $binding = $repo->binding($companyid, $catalogid, $userid);
        $groups = new enrolment_group();
        $allocations = new enrolment_allocation();
        $operation = $item["operation"];
        if ($binding) {
            $native->user_record($binding, $mapping, $instance);
            $source = $repo->class_record($companyid, $catalogid, (int)$binding->classid);
            $groups->require_group($source, $courseid);
        }
        if ($operation === "suspend") {
            $this->suspend_owned($binding, $mapping, $instance, $source);
        } else if ($operation === "repair") {
            // Missing projection only; do not adopt or recreate native enrolments.
            $groups->require_capacity($source, 0);
            $groups->add($source, $binding);
        } else {
            $target = $repo->class_record($companyid, $catalogid, $plan["classid"]);
            $groups->require_group($target, $courseid);
            $groups->require_capacity($target, 1);
            if ($operation === "transfer") {
                $groups->remove($source, $binding);
            } else if ($operation === "resume") {
                $allocations->change($binding, true);
                $plugin->update_user_enrol($instance, $userid, ENROL_USER_ACTIVE);
            } else if ($operation === "allocate") {
                $allocid = $allocations->allocate($companyid, $item["licenseid"], $userid);
                if ($binding) {
                    $plugin->update_user_enrol($instance, $userid, ENROL_USER_ACTIVE);
                    $binding->allocid = $allocid;
                } else {
                    if ($DB->record_exists("user_enrolments", ["enrolid" => $instance->id, "userid" => $userid])) {
                        throw new moodle_exception("corporateenrolconflict", "koperedashboard_corporate");
                    }
                    $plugin->enrol_user($instance, $userid, null, 0, 0, ENROL_USER_ACTIVE, false);
                    role_assign($mapping->roleid, $userid, \context_course::instance($courseid)->id,
                        "enrol_self", $instance->id);
                    $ueid = $DB->get_field("user_enrolments", "id",
                        ["enrolid" => $instance->id, "userid" => $userid], MUST_EXIST);
                    $binding = (object)["companyid" => $companyid, "catalogid" => $catalogid, "userid" => $userid,
                        "classid" => $target->id, "allocid" => $allocid, "instanceid" => $mapping->id,
                        "ueid" => $ueid, "status" => 1, "revision" => 0, "timecreated" => time(),
                        "timemodified" => time()];
                    $binding->id = $DB->insert_record("koperedashboard_corp_enrol", $binding);
                }
            } else {
                throw new moodle_exception("invalidfield", "koperedashboard_corporate");
            }
            if ($operation === "resume" || ($operation === "allocate" && !$binding->status)) {
                role_assign($mapping->roleid, $userid, \context_course::instance($courseid)->id,
                    "enrol_self", $instance->id);
            }
            $binding->classid = $target->id;
            $binding->status = 1;
            $groups->add($target, $binding);
        }
        $this->persist($binding, $mapping, $instance, $operation);
    }

    /**
     * Reconcile a stored binding under the shared lock.
     *
     * This internal path can only suspend an intact, expired corporate entitlement.
     * It cannot grant, resume, adopt, repair or delete a native enrolment.
     *
     * @param int $bindingid Binding identifier.
     * @return string Outcome.
     */
    public function reconcile(int $bindingid): string {
        return (new member_service())->locked(function() use ($bindingid) {
            global $DB;
            $binding = $DB->get_record("koperedashboard_corp_enrol", ["id" => $bindingid]);
            if (!$binding) {
                return "none";
            }
            $state = (new enrolment_consistency())->inspect_record($binding);
            if ($state !== "expired") {
                return $state;
            }
            $catalog = $DB->get_record("koperedashboard_corp_course", [
                "id" => $binding->catalogid, "companyid" => $binding->companyid,
            ], "*", MUST_EXIST);
            $mapping = $DB->get_record("koperedashboard_corp_enrolinst", [
                "id" => $binding->instanceid, "companyid" => $binding->companyid, "catalogid" => $binding->catalogid,
            ], "*", MUST_EXIST);
            $source = $DB->get_record("koperedashboard_corp_class", [
                "id" => $binding->classid, "companyid" => $binding->companyid, "catalogid" => $binding->catalogid,
            ], "*", MUST_EXIST);
            $instance = (new enrolment_instance())->checked($mapping, (int)$catalog->courseid);
            $this->suspend_owned($binding, $mapping, $instance, $source);
            $this->persist($binding, $mapping, $instance, "expired");
            return "suspended";
        });
    }

    /**
     * Suspend only the verified native enrolment, owned role and group.
     *
     * @param stdClass $binding Binding.
     * @param stdClass $mapping Instance mapping.
     * @param stdClass $instance Native instance.
     * @param stdClass $source Owned class.
     */
    private function suspend_owned(stdClass $binding, stdClass $mapping, stdClass $instance, stdClass $source): void {
        (new enrolment_instance())->user_record($binding, $mapping, $instance);
        $groups = new enrolment_group();
        $groups->require_group($source, (int)$instance->courseid);
        $groups->owned($source, $binding, true);
        $groups->remove($source, $binding);
        enrol_get_plugin("self")->update_user_enrol($instance, $binding->userid, ENROL_USER_SUSPENDED);
        role_unassign($mapping->roleid, $binding->userid, \context_course::instance($instance->courseid)->id,
            "enrol_self", $instance->id);
        (new enrolment_allocation())->change($binding, false);
        $binding->status = 0;
    }

    /**
     * Persist a verified transition and its audit event.
     *
     * @param stdClass $binding Binding.
     * @param stdClass $mapping Instance mapping.
     * @param stdClass $instance Native instance.
     * @param string $operation Audit action.
     */
    private function persist(stdClass $binding, stdClass $mapping, stdClass $instance, string $operation): void {
        global $DB;
        $binding->revision = (int)$binding->revision + 1;
        $binding->timemodified = time();
        $DB->update_record("koperedashboard_corp_enrol", $binding);
        (new enrolment_instance())->user_record($binding, $mapping, $instance);
        enrolment_service::audit($binding, $operation);
    }
}
