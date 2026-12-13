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
 * Scoped administrative report source.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\report;

use koperedashboard_corporate\repository\dashboard_repository;
use koperedashboard_corporate\service\class_group;
use context_course;
use moodle_exception;

/**
 * Read administrative records with source-specific company, course and group checks.
 */
final class operational_provider implements provider {
    /** @var string Report type. */
    private string $type;

    /**
     * Construct the selected operational source.
     *
     * @param string $type Report type.
     */
    public function __construct(string $type) {
        $this->type = $type;
    }

    /**
     * Return explicitly allowed columns only.
     *
     * @return array
     */
    public function columns(): array {
        $keys = [
            "members" => ["name", "status", "suspended", "created"],
            "catalogue" => ["course", "status", "created"],
            "classes" => ["course", "classname", "capacity", "status", "created"],
            "licences" => ["course", "capacity", "used", "available", "unlimited", "validfrom", "validuntil", "status"],
            "enrolments" => ["name", "course", "classname", "status", "suspended", "created"],
            "movements" => ["course", "action", "created"],
        ];
        return columns::labels($keys[$this->type]);
    }

    /**
     * Resolve visible course choices without reading unrelated sources.
     *
     * @param int $companyid Company.
     * @return array
     */
    public function courses(int $companyid): array {
        (new registry())->require_source($companyid, $this->type);
        if ($this->type === "members") {
            return [];
        }
        $courses = (new dashboard_repository())->courses($companyid);
        if (in_array($this->type, ["classes", "enrolments"], true)) {
            $courses = array_filter($courses, static function($course) {
                return can_access_course(get_course($course->id), null, "", true);
            });
        }
        return $courses;
    }

    /**
     * Stream records, never include internal markers, emails or audit payloads.
     *
     * @param array $filter Filters.
     * @return iterable
     */
    public function rows(array $filter): iterable {
        $company = $filter["companyid"];
        (new registry())->require_source($company, $this->type);
        if ($this->type === "members") {
            yield from $this->members($filter);
            return;
        }
        $courses = $this->courses($company);
        if ($filter["catalogid"] && !isset($courses[$filter["catalogid"]])) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        foreach ($courses as $link => $course) {
            if ($filter["catalogid"] && $link !== $filter["catalogid"]) {
                continue;
            }
            if ($this->type === "licences") {
                yield from $this->licences($filter, $course, $link);
            } else {
                yield from $this->course_rows($filter, $course, $link);
            }
        }
    }

    /**
     * Stream membership records using the scoped repository.
     *
     * @param array $filter Filters.
     * @return iterable
     */
    private function members(array $filter): iterable {
        global $DB;
        $params = ["companyid" => $filter["companyid"]];
        $sql = "SELECT m.id, m.status, m.timecreated, u.firstname, u.lastname, u.firstnamephonetic,
                u.lastnamephonetic, u.middlename, u.alternatename, u.suspended
            FROM {koperedashboard_corp_member} m JOIN {user} u ON u.id = m.userid
            WHERE m.companyid = :companyid AND u.deleted = 0 ORDER BY m.id";
        $records = $DB->get_recordset_sql($sql, $params);
        try {
            foreach ($records as $record) {
                if ($this->matches($filter, $record->status, $record->timecreated, fullname($record))) {
                    yield ["name" => fullname($record), "status" => columns::yesno((bool)$record->status),
                        "suspended" => columns::yesno((bool)$record->suspended), "created" => userdate($record->timecreated)];
                }
            }
        } finally {
            $records->close();
        }
    }

    /**
     * Resolve consistent native-visible groups for classes and enrolments.
     *
     * @param int $companyid Company.
     * @param int $link Catalogue link.
     * @param int $courseid Native course.
     * @return array
     */
    public function classes(int $companyid, int $link, int $courseid): array {
        global $DB, $CFG, $USER;
        (new registry())->require_source($companyid, $this->type);
        $record = $DB->get_record_sql("SELECT c.id, c.category, c.visible
            FROM {koperedashboard_corp_course} l JOIN {course} c ON c.id = l.courseid
            WHERE l.id = :linkid AND l.companyid = :companyid", ["linkid" => $link, "companyid" => $companyid]);
        if (!$record || (int)$record->id !== $courseid
                || !(new \koperedashboard_corporate\repository\catalog_repository())->visible($record)
                || !can_access_course(get_course($courseid), null, "", true)
                || !in_array($this->type, ["classes", "enrolments"], true)) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        require_once($CFG->dirroot . "/group/lib.php");
        $course = get_course($courseid);
        $context = context_course::instance($courseid);
        if ($this->type === "enrolments" && (!has_capability("moodle/course:viewparticipants", $context)
                || !has_capability("moodle/user:viewdetails", $context))) {
            return [];
        }
        $separate = (int)$course->groupmode === SEPARATEGROUPS
            && !has_capability("moodle/site:accessallgroups", $context);
        $visible = groups_get_all_groups($courseid, $separate ? $USER->id : 0,
            $separate ? $course->defaultgroupingid : 0);
        $result = [];
        $groups = new class_group();
        foreach ($DB->get_records("koperedashboard_corp_class",
                ["companyid" => $companyid, "catalogid" => $link], "id ASC") as $class) {
            if (isset($visible[$class->groupid]) && $groups->consistency($class, $courseid) === "ok") {
                $result[(int)$class->id] = $class;
            }
        }
        return $result;
    }

    /**
     * Stream a course-specific administrative source.
     *
     * @param array $filter Filters.
     * @param \stdClass $course Course.
     * @param int $link Catalogue link.
     * @return iterable
     */
    private function course_rows(array $filter, \stdClass $course, int $link): iterable {
        global $DB;
        $company = $filter["companyid"];
        $name = format_string($course->fullname, true, ["context" => context_course::instance($course->id)]);
        if ($this->type === "catalogue") {
            $record = $DB->get_record("koperedashboard_corp_course", ["id" => $link, "companyid" => $company]);
            if ($record && $this->matches($filter, $record->status, $record->timecreated, $name)) {
                yield ["course" => $name, "status" => columns::yesno((bool)$record->status),
                    "created" => userdate($record->timecreated)];
            }
            return;
        }
        if ($this->type === "movements") {
            yield from $this->movements($filter, $link, $name);
            return;
        }
        $classes = $this->classes($company, $link, (int)$course->id);
        if ($filter["classid"] && !isset($classes[$filter["classid"]])) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        foreach ($classes as $class) {
            if ($filter["classid"] && $filter["classid"] !== (int)$class->id) {
                continue;
            }
            if ($this->type === "classes") {
                if ($this->matches($filter, $class->status, $class->timecreated, $class->name . " " . $name)) {
                    yield ["course" => $name, "classname" => $class->name, "capacity" => $class->capacity,
                        "status" => columns::yesno((bool)$class->status), "created" => userdate($class->timecreated)];
                }
            } else {
                yield from $this->enrolments($filter, $link, $class, $name, (int)$course->id);
            }
        }
    }

    /**
     * Report administrative enrolment status, not native course access.
     *
     * @param array $filter Filters.
     * @param int $link Catalogue link.
     * @param \stdClass $class Class.
     * @param string $name Course name.
     * @param int $courseid Native course.
     * @return iterable
     */
    private function enrolments(array $filter, int $link, \stdClass $class, string $name, int $courseid): iterable {
        global $DB;
        $params = ["companyid" => $filter["companyid"], "catalogid" => $link, "classid" => $class->id,
            "courseid" => $courseid, "method" => "self", "groupid" => $class->groupid,
            "component" => "koperedashboard_corporate"];
        $groupcheck = "EXISTS (SELECT 1 FROM {groups_members} gm WHERE gm.groupid = :groupid
            AND gm.userid = b.userid AND gm.component = :component AND gm.itemid = b.id)";
        if (has_capability("moodle/site:accessallgroups", context_course::instance($courseid))) {
            $groupcheck = "(b.status = 0 OR " . $groupcheck . ")";
        }
        $sql = "SELECT b.id, b.status, b.timecreated, u.firstname, u.lastname, u.firstnamephonetic,
                u.lastnamephonetic, u.middlename, u.alternatename, u.suspended
            FROM {koperedashboard_corp_enrol} b JOIN {user} u ON u.id = b.userid
            JOIN {koperedashboard_corp_member} m ON m.companyid = b.companyid AND m.userid = b.userid
            JOIN {koperedashboard_corp_enrolinst} i ON i.id = b.instanceid AND i.companyid = b.companyid
                AND i.catalogid = b.catalogid
            JOIN {enrol} e ON e.id = i.enrolid AND e.courseid = :courseid AND e.enrol = :method AND e.name = i.marker
            JOIN {user_enrolments} ue ON ue.id = b.ueid AND ue.enrolid = e.id AND ue.userid = b.userid
            WHERE b.companyid = :companyid AND b.catalogid = :catalogid AND b.classid = :classid AND u.deleted = 0
                AND " . $groupcheck . " ORDER BY b.id";
        $records = $DB->get_recordset_sql($sql, $params);
        try {
            foreach ($records as $record) {
                if ($this->matches($filter, $record->status, $record->timecreated, fullname($record))) {
                    yield ["name" => fullname($record), "course" => $name, "classname" => $class->name,
                        "status" => columns::yesno((bool)$record->status), "suspended" => columns::yesno((bool)$record->suspended),
                        "created" => userdate($record->timecreated)];
                }
            }
        } finally {
            $records->close();
        }
    }

    /**
     * Stream non-personal licence ledger entries, never raw audit JSON.
     *
     * @param array $filter Filters.
     * @param int $link Catalogue link.
     * @param string $name Course name.
     * @return iterable
     */
    private function movements(array $filter, int $link, string $name): iterable {
        global $DB;
        $sql = "SELECT h.id, h.action, h.timecreated FROM {koperedashboard_corp_ledger} h
            JOIN {koperedashboard_corp_license} l ON l.id = h.licenseid AND l.companyid = h.companyid
            WHERE h.companyid = :companyid AND l.catalogid = :catalogid ORDER BY h.id";
        $records = $DB->get_recordset_sql($sql, ["companyid" => $filter["companyid"], "catalogid" => $link]);
        try {
            foreach ($records as $record) {
                $action = get_string_manager()->string_exists("licenseaction_" . $record->action, "koperedashboard_corporate")
                    ? get_string("licenseaction_" . $record->action, "koperedashboard_corporate")
                    : get_string("dashboard_unknownmovement", "koperedashboard_corporate");
                if ($this->matches($filter, -1, $record->timecreated, $name . " " . $action)) {
                    yield ["course" => $name, "action" => $action, "created" => userdate($record->timecreated)];
                }
            }
        } finally {
            $records->close();
        }
    }

    /**
     * Use the dashboard lot aggregates and fail closed on inconsistent accounting.
     *
     * @param array $filter Filters.
     * @param \stdClass $course Course.
     * @param int $link Catalogue link.
     * @return iterable
     */
    private function licences(array $filter, \stdClass $course, int $link): iterable {
        global $DB;
        $name = format_string($course->fullname, true, ["context" => context_course::instance($course->id)]);
        $enabled = $DB->record_exists("koperedashboard_corp_company", ["id" => $filter["companyid"], "status" => 1])
            && (int)$course->linkstatus === 1;
        $now = time();
        foreach ((new dashboard_repository())->lots($filter["companyid"], [$link]) as $lot) {
            if (!$this->matches($filter, $lot->status, 0, $name)) {
                continue;
            }
            $used = (int)$lot->usedunits;
            $valid = $enabled && (int)$lot->status === 1 && $now >= (int)$lot->validfrom
                && (!$lot->validuntil || $now < (int)$lot->validuntil);
            $invalid = $lot->invalidunits || $used < 0 || (!$lot->unlimited && $used > $lot->quantity);
            yield ["course" => $name, "capacity" => $lot->unlimited ? null : $lot->quantity,
                "used" => $invalid ? null : $used, "available" => $invalid || $lot->unlimited ? null :
                    ($valid ? (int)$lot->quantity - $used : 0),
                "unlimited" => columns::yesno((bool)$lot->unlimited),
                "validfrom" => $lot->validfrom ? userdate($lot->validfrom) : null,
                "validuntil" => $lot->validuntil ? userdate($lot->validuntil) : null,
                "status" => columns::yesno((bool)$lot->status)];
        }
    }

    /**
     * Apply only relevant filters to administrative records.
     *
     * @param array $filter Filters.
     * @param int $status Status.
     * @param int $created Creation timestamp.
     * @param string $search Display text.
     * @return bool
     */
    private function matches(array $filter, int $status, int $created, string $search): bool {
        return ($filter["status"] < 0 || $filter["status"] === $status)
            && $created >= $filter["from"] && (!$filter["until"] || $created < $filter["until"])
            && ($filter["query"] === "" || \core_text::strpos(\core_text::strtolower($search),
                \core_text::strtolower($filter["query"])) !== false);
    }
}
