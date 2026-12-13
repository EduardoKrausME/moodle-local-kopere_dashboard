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
 * Explicit-user authorization for unattended notifications.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\notification;

use context_course;
use context_system;
use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\repository\grant_repository;
use local_kopere_dashboard\api\subplugin_manager;
use stdClass;

/**
 * Authorize the actual recipient and configuring manager without changing the cron session.
 */
final class recipient_access {
    /**
     * Find an eligible account. Never send to guest, deleted or suspended accounts.
     *
     * @param int $userid Account.
     * @return stdClass|false
     */
    public function user(int $userid) {
        global $CFG, $DB;
        if ($userid <= 0 || $userid === (int)$CFG->siteguest) {
            return false;
        }
        return $DB->get_record("user", ["id" => $userid, "deleted" => 0, "suspended" => 0, "confirmed" => 1]);
    }

    /**
     * Check current corporate and native grants for an explicit account.
     *
     * @param int $companyid Company.
     * @param int $userid Account.
     * @param string $operation Operation.
     * @param bool $allowglobal Allow the explicit global manager role for the configuring owner.
     * @return bool
     */
    public function manager(int $companyid, int $userid, string $operation, bool $allowglobal = false): bool {
        global $DB;
        $caps = company_access::operation_capabilities();
        if (!isset($caps[$operation]) || !$this->user($userid)
                || !subplugin_manager::is_plugin_enabled("koperedashboard_corporate")
                || !$DB->record_exists("koperedashboard_corp_company", ["id" => $companyid, "status" => 1])) {
            return false;
        }
        $context = context_system::instance();
        if (!has_capability(company_access::VIEW, $context, $userid)
                || !has_capability($caps[$operation], $context, $userid)) {
            return false;
        }
        $grants = new grant_repository();
        return ($allowglobal && has_capability(company_access::MANAGE_ALL, $context, $userid))
            || ($grants->has_grant($userid, $companyid, "view") && $grants->has_grant($userid, $companyid, $operation));
    }

    /**
     * Resolve a visible linked course. Hidden categories and courses are conservatively excluded.
     *
     * @param int $companyid Company.
     * @param int $catalogid Link.
     * @return stdClass|false
     */
    public function course(int $companyid, int $catalogid) {
        global $DB;
        $link = $DB->get_record("koperedashboard_corp_course",
            ["id" => $catalogid, "companyid" => $companyid, "status" => 1]);
        if (!$link || !$DB->record_exists("koperedashboard_corp_company", ["id" => $companyid, "status" => 1])) {
            return false;
        }
        $course = $DB->get_record("course", ["id" => $link->courseid, "visible" => 1]);
        if (!$course || (int)$course->id === SITEID || !$course->category) {
            return false;
        }
        $category = $DB->get_record("course_categories", ["id" => $course->category], "id,path,visible");
        if (!$category || !$category->visible) {
            return false;
        }
        $ids = array_filter(array_map("intval", explode("/", $category->path)));
        if (!$ids) {
            return false;
        }
        $ancestors = $DB->get_records_list("course_categories", "id", $ids, "", "id,visible");
        if (count($ancestors) !== count($ids)) {
            return false;
        }
        foreach ($ancestors as $ancestor) {
            if (!$ancestor->visible) {
                return false;
            }
        }
        return $course;
    }

    /**
     * Verify native permission to inspect a course for the source rule.
     *
     * @param stdClass $course Visible course.
     * @param int $userid Explicit user.
     * @param string $key Rule.
     * @return bool
     */
    public function native_manager(stdClass $course, int $userid, string $key): bool {
        if (!\core_course_category::can_view_course_info($course, $userid) || !can_access_course($course, $userid, "", true)) {
            return false;
        }
        $context = context_course::instance($course->id);
        $operation = rules::get($key)[0];
        $caps = [];
        if (in_array($operation, ["manageclasses", "manageenrolments", "viewprogress", "viewcertificates"], true)) {
            // Fail closed for group-restricted managers; no arbitrary cron-user group lookups.
            $caps = ["moodle/site:accessallgroups", "moodle/course:viewparticipants", "moodle/user:viewdetails"];
        }
        if (in_array($operation, ["manageclasses", "manageenrolments"], true)) {
            $caps[] = "moodle/course:managegroups";
        }
        if ($operation === "viewprogress") {
            $caps[] = "report/progress:view";
        }
        if ($key === "inactive") {
            $caps[] = "moodle/course:viewhiddenuserfields";
        }
        if ($key === "completed") {
            $caps[] = "report/completion:view";
        }
        foreach ($caps as $cap) {
            if (!has_capability($cap, $context, $userid)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Check the authorizing owner of an enabled rule.
     *
     * @param stdClass $rule Rule configuration.
     * @return bool
     */
    public function owner(stdClass $rule): bool {
        $owner = (int)$rule->ownerid;
        $company = (int)$rule->companyid;
        return $rule->enabled && $this->manager($company, $owner, "managenotifications", true)
            && $this->manager($company, $owner, rules::get($rule->rulekey)[0], true);
    }

    /**
     * Resolve explicit delegated recipients, not all site administrators.
     *
     * @param stdClass $rule Rule configuration.
     * @return array
     */
    public function managers(stdClass $rule): array {
        global $DB;
        $records = $DB->get_records("koperedashboard_corp_grant", ["companyid" => $rule->companyid,
            "permission" => rules::get($rule->rulekey)[0], "status" => 1], "userid ASC", "id,userid", 0, 51);
        // Do not silently choose the first managers in an oversized recipient set.
        if (count($records) > 50) {
            return [];
        }
        $users = [];
        foreach ($records as $record) {
            if ($this->manager((int)$rule->companyid, (int)$record->userid, rules::get($rule->rulekey)[0])) {
                $users[] = (int)$record->userid;
            }
        }
        return $users;
    }
}
