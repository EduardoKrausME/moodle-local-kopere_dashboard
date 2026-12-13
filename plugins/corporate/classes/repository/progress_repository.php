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
 * Authorized academic participant selection.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\repository;

use context_course;
use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\service\class_group;
use moodle_exception;
use stdClass;

/**
 * Resolve eligible corporate participants before any academic reads.
 */
final class progress_repository {
    /** @var string Corporate read operation. */
    private string $operation;

    /**
     * Select an explicitly supported read scope.
     *
     * @param string $operation Corporate operation.
     */
    public function __construct(string $operation = "viewprogress") {
        if (!in_array($operation, ["viewprogress", "viewcertificates"], true)) {
            throw new \coding_exception("Unsupported academic read operation");
        }
        $this->operation = $operation;
    }

    /**
     * Check native course reporting permissions.
     *
     * @param int $courseid Native course.
     * @return bool
     */
    public function allowed(int $courseid): bool {
        $context = context_course::instance($courseid);
        $capabilities = ["moodle/course:viewparticipants", "moodle/user:viewdetails"];
        if ($this->operation === "viewprogress") {
            $capabilities[] = "report/progress:view";
        }
        foreach ($capabilities as $capability) {
            if (!has_capability($capability, $context)) {
                return false;
            }
        }
        return can_access_course(get_course($courseid), null, "", true);
    }

    /**
     * Return only courses with native reporting permission.
     *
     * @param int $companyid Company.
     * @return array
     */
    public function courses(int $companyid): array {
        global $DB;
        (new company_access())->require_permission($companyid, $this->operation);
        $records = $DB->get_recordset_sql("SELECT l.id AS linkid, c.id, c.fullname, c.category, c.visible
            FROM {koperedashboard_corp_course} l JOIN {course} c ON c.id = l.courseid
            WHERE l.companyid = :companyid ORDER BY c.fullname, l.id", ["companyid" => $companyid]);
        $result = [];
        $visibility = new catalog_repository();
        try {
            foreach ($records as $course) {
                if ($visibility->visible($course) && $this->allowed((int)$course->id)) {
                    $result[(int)$course->linkid] = $course;
                }
            }
        } finally {
            $records->close();
        }
        return $result;
    }

    /**
     * Resolve a course and recheck scope.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue.
     * @return stdClass
     */
    public function course(int $companyid, int $catalogid): stdClass {
        global $DB;
        (new company_access())->require_permission($companyid, $this->operation);
        $record = $DB->get_record_sql("SELECT c.id, c.fullname, c.category, c.visible
            FROM {koperedashboard_corp_course} l JOIN {course} c ON c.id = l.courseid
            WHERE l.id = :catalogid AND l.companyid = :companyid",
            ["catalogid" => $catalogid, "companyid" => $companyid]);
        if (!$record || !(new catalog_repository())->visible($record) || !$this->allowed((int)$record->id)) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        return get_course($record->id);
    }

    /**
     * Resolve consistent classes in the actor's native group scope.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue.
     * @param stdClass $course Previously authorized course.
     * @return array
     */
    public function classes(int $companyid, int $catalogid, stdClass $course): array {
        global $DB, $USER, $CFG;
        require_once($CFG->dirroot . "/group/lib.php");
        $authorized = $this->course($companyid, $catalogid);
        if ((int)$authorized->id !== (int)$course->id) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        // Use freshly authorized native metadata, not caller-supplied group settings.
        $course = $authorized;
        $context = context_course::instance($course->id);
        $all = has_capability("moodle/site:accessallgroups", $context);
        $separate = !$all && (int)$course->groupmode === SEPARATEGROUPS;
        $allowed = groups_get_all_groups($course->id, $separate ? $USER->id : 0,
            $separate ? $course->defaultgroupingid : 0);
        $records = $DB->get_records("koperedashboard_corp_class",
            ["companyid" => $companyid, "catalogid" => $catalogid], "name ASC, id ASC");
        $result = [];
        $groups = new class_group();
        foreach ($records as $record) {
            if (isset($allowed[$record->groupid])
                    && $groups->consistency($record, (int)$course->id) === "ok") {
                $result[(int)$record->id] = $record;
            }
        }
        return $result;
    }

    /**
     * Query active, consistent, owned enrolments only.
     * Never count unverified or external participants.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue.
     * @param int $classid Class filter.
     * @param string $query Name filter.
     * @param int $offset Page offset.
     * @param int $userid Optional exact participant filter.
     * @return array
     */
    public function participants(int $companyid, int $catalogid, int $classid, string $query,
            int $offset, int $userid = 0): array {
        global $DB, $CFG;
        $course = $this->course($companyid, $catalogid);
        $classes = $this->classes($companyid, $catalogid, $course);
        if ($classid && !isset($classes[$classid])) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        if (!$classes || !enrol_is_enabled("self")) {
            return ["total" => 0, "records" => []];
        }
        $ids = $classid ? [$classid] : array_keys($classes);
        $context = context_course::instance($course->id);
        $params = ["companyid" => $companyid, "catalogid" => $catalogid,
            "courseid" => $course->id, "contextid" => $context->id, "method" => "self",
            "guestid" => (int)$CFG->siteguest,
            "rolecomponent" => "enrol_self", "groupcomponent" => "koperedashboard_corporate", "emptypassword" => ""];
        $where = "b.companyid = :companyid AND b.catalogid = :catalogid AND b.status = 1
            AND u.deleted = 0 AND u.suspended = 0 AND u.confirmed = 1 AND u.id <> :guestid
            AND e.courseid = :courseid AND e.enrol = :method AND e.name = i.marker AND e.roleid = i.roleid
            AND e.password IS NOT NULL AND e.password <> :emptypassword
            AND e.status = 0 AND e.customint6 = 0 AND e.customint1 = 0 AND e.customint2 = 0
            AND e.customint5 = 0 AND e.enrolperiod = 0 AND e.expirynotify = 0
            AND e.enrolstartdate = 0 AND e.enrolenddate = 0
            AND ue.status = 0 AND ue.timestart = 0 AND ue.timeend = 0
            AND EXISTS (SELECT 1 FROM {role_assignments} ra WHERE ra.userid = b.userid
                AND ra.contextid = :contextid AND ra.roleid = i.roleid
                AND ra.component = :rolecomponent AND ra.itemid = e.id)
            AND EXISTS (SELECT 1 FROM {groups_members} gm WHERE gm.userid = b.userid
                AND gm.groupid = cl.groupid AND gm.component = :groupcomponent AND gm.itemid = b.id)";
        if ($userid) {
            $where .= " AND u.id = :userid";
            $params["userid"] = $userid;
        }
        if ($query !== "") {
            $like = "%" . $DB->sql_like_escape(trim($query)) . "%";
            $where .= " AND (" . $DB->sql_like("u.firstname", ":first", false)
                . " OR " . $DB->sql_like("u.lastname", ":last", false) . ")";
            $params += ["first" => $like, "last" => $like];
        }
        $from = " FROM {koperedashboard_corp_enrol} b JOIN {user} u ON u.id = b.userid
            JOIN {koperedashboard_corp_member} m ON m.companyid = b.companyid AND m.userid = b.userid AND m.status = 1
            JOIN {koperedashboard_corp_class} cl ON cl.id = b.classid AND cl.companyid = b.companyid
                AND cl.catalogid = b.catalogid
            JOIN {koperedashboard_corp_enrolinst} i ON i.id = b.instanceid AND i.companyid = b.companyid
                AND i.catalogid = b.catalogid
            JOIN {enrol} e ON e.id = i.enrolid
            JOIN {user_enrolments} ue ON ue.id = b.ueid AND ue.userid = b.userid AND ue.enrolid = e.id
            JOIN {koperedashboard_corp_alloc} a ON a.id = b.allocid AND a.userid = b.userid
                AND a.status = 1 AND a.units = 1
            JOIN {koperedashboard_corp_license} l ON l.id = a.licenseid AND l.companyid = b.companyid
                AND l.catalogid = b.catalogid WHERE " . $where;
        // One query, chunked IN predicates avoid per-expression limits.
        $parts = [];
        foreach (array_chunk($ids, 500) as $index => $chunk) {
            [$in, $inparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, "class" . $index . "_");
            $parts[] = "b.classid " . $in;
            $params += $inparams;
        }
        $from .= " AND (" . implode(" OR ", $parts) . ")";
        $fields = "b.id AS bindingid, u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic,
            u.middlename, u.alternatename, b.classid, cl.name AS classname, cl.groupid, b.timecreated AS bindingcreated";
        return ["total" => $DB->count_records_sql("SELECT COUNT(1)" . $from, $params),
            "records" => $DB->get_records_sql("SELECT " . $fields . $from . " ORDER BY u.lastname, u.firstname, u.id",
                $params, max(0, $offset), 25)];
    }
}
