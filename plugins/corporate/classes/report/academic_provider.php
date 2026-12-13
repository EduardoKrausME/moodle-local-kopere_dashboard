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
 * Academic and certificate report adapter.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\report;

use koperedashboard_corporate\repository\progress_repository;
use koperedashboard_corporate\service\academic_grade;
use koperedashboard_corporate\service\certificate_service;
use koperedashboard_corporate\service\progress_service;
use moodle_exception;

/**
 * Reuse existing native visibility and ownership checks without writing academic records.
 */
final class academic_provider implements provider {
    /** @var string Report type. */
    private string $type;

    /**
     * Select supported academic report.
     *
     * @param string $type Report type.
     */
    public function __construct(string $type) {
        $this->type = $type;
    }

    /**
     * Return permitted display fields; grades are a separate report.
     *
     * @return array
     */
    public function columns(): array {
        $keys = ["name", "course", "classname"];
        if ($this->type === "progress") {
            $keys = array_merge($keys, ["progress", "complete", "pending", "completion", "lastaccess"]);
        } else if ($this->type === "grades") {
            $keys = array_merge($keys, ["activity", "item", "grade"]);
        } else {
            $keys = array_merge($keys, ["certificate", "issued", "document"]);
        }
        return columns::labels($keys);
    }

    /**
     * Stream only authorized academic values.
     *
     * @param array $filter Filters.
     * @return iterable
     */
    public function rows(array $filter): iterable {
        $company = $filter["companyid"];
        (new registry())->require_source($company, $this->type);
        if ($this->type === "certificates") {
            $service = new certificate_service();
            foreach ($service->issued_rows($company, $filter["catalogid"], $filter["classid"],
                    $filter["query"], $filter["from"], $filter["until"]) as $entry) {
                $row = $entry["row"];
                $row["document"] = columns::yesno($row["hasfile"]);
                yield $row;
            }
            return;
        }
        $repo = new progress_repository();
        $courses = $repo->courses($company);
        if ($this->type === "grades") {
            $courses = array_filter($courses, static function($course) use ($company) {
                return (new academic_grade())->allowed($company, (int)$course->id);
            });
        }
        if ($filter["catalogid"] && !isset($courses[$filter["catalogid"]])) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $service = new progress_service();
        $scanned = 0;
        foreach ($courses as $link => $course) {
            if ($filter["catalogid"] && $filter["catalogid"] !== $link) {
                continue;
            }
            $coursename = format_string($course->fullname, true, ["context" => \context_course::instance($course->id)]);
            for ($offset = 0;; $offset += 25) {
                $batch = $service->page($company, $link, $filter["classid"], $filter["query"], $offset, 30);
                foreach ($batch["rows"] as $row) {
                    if (++$scanned > 250) {
                        throw new moodle_exception("report_limit", "koperedashboard_corporate");
                    }
                    $row["course"] = $coursename;
                    if ($this->type === "grades") {
                        $detail = $service->individual($company, $link, $row["userid"]);
                        foreach ($detail["grades"] as $grade) {
                            yield ["name" => $row["name"], "course" => $coursename, "classname" => $row["classname"],
                                "activity" => $grade["name"], "item" => $grade["item"], "grade" => $grade["value"]];
                        }
                    } else {
                        $row["completion"] = $row["coursecomplete"] === null ? null : columns::yesno($row["coursecomplete"]);
                        $row["lastaccess"] = !$row["accessknown"] ? null : ($row["lastaccess"]
                            ? userdate($row["lastaccess"]) : get_string("report_noaccess", "koperedashboard_corporate"));
                        if ($row["progress"] === null) {
                            $row["complete"] = null;
                            $row["pending"] = null;
                        }
                        yield $row;
                    }
                }
                if (count($batch["rows"]) < 25) {
                    break;
                }
            }
        }
    }
}
