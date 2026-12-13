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
 * Company-scoped certificate listing and document authorization.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use context_course;
use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\certificate\certificatebeautiful_provider;
use koperedashboard_corporate\certificate\provider;
use koperedashboard_corporate\repository\progress_repository;
use moodle_exception;
use stored_file;

/**
 * Intersect native issuer permission with corporate participant ownership before counting or displaying.
 */
final class certificate_service {
    /** @var provider Optional native issuer. */
    private provider $issuer;

    /**
     * Initialize the optional provider.
     *
     * @param provider|null $issuer Provider, default Certificate Beautiful.
     */
    public function __construct(?provider $issuer = null) {
        $this->issuer = $issuer ?? new certificatebeautiful_provider();
    }

    /**
     * List courses with an authorized certificate activity.
     *
     * @param int $companyid Company.
     * @return array
     */
    public function courses(int $companyid): array {
        (new company_access())->require_permission($companyid, "viewcertificates");
        if (!$this->issuer->available()) {
            return [];
        }
        $result = [];
        foreach ((new progress_repository("viewcertificates"))->courses($companyid) as $link => $course) {
            if ($this->issuer->activities((int)$course->id)) {
                $result[$link] = $course;
            }
        }
        return $result;
    }

    /**
     * Scan authorized issues in participant batches, counting only after native availability checks.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue filter, zero for all.
     * @param int $classid Class filter.
     * @param string $query Participant name.
     * @param int $from Inclusive time.
     * @param int $until Exclusive time.
     * @param int $offset Page offset.
     * @return array
     */
    public function listing(int $companyid, int $catalogid, int $classid, string $query,
            int $from, int $until, int $offset): array {
        (new company_access())->require_permission($companyid, "viewcertificates");
        if ($from < 0 || $until < 0 || ($until && $until <= $from) || ($classid && !$catalogid)) {
            throw new moodle_exception("invalidfield", "koperedashboard_corporate");
        }
        $result = ["available" => $this->issuer->available(), "total" => 0, "people" => 0,
            "coursecount" => 0, "rows" => []];
        if (!$result["available"]) {
            return $result;
        }
        $people = [];
        $courseids = [];
        foreach ($this->issued_rows($companyid, $catalogid, $classid, $query, $from, $until, max(0, $offset), 25) as $entry) {
            $people[$entry["userid"]] = true;
            $courseids[$entry["row"]["catalogid"]] = true;
            if ($result["total"] >= $offset && count($result["rows"]) < 25) {
                $result["rows"][] = $entry["row"];
            }
            $result["total"]++;
        }
        $result["people"] = count($people);
        $result["coursecount"] = count($courseids);
        return $result;
    }

    /**
     * Stream authorized certificate display records for reuse by reports.
     *
     * @param int $companyid Company.
     * @param int $catalogid Course filter.
     * @param int $classid Class filter.
     * @param string $query Name filter.
     * @param int $from Inclusive time.
     * @param int $until Exclusive time.
     * @param int $fileoffset First row requiring document lookup.
     * @param int $filelimit Number of document lookups; zero means unlimited.
     * @return iterable
     */
    public function issued_rows(int $companyid, int $catalogid, int $classid, string $query, int $from, int $until,
            int $fileoffset = 0, int $filelimit = 0): iterable {
        (new company_access())->require_permission($companyid, "viewcertificates");
        if ($from < 0 || $until < 0 || ($until && $until <= $from) || ($classid && !$catalogid)) {
            throw new moodle_exception("invalidfield", "koperedashboard_corporate");
        }
        if (!$this->issuer->available()) {
            return;
        }
        $courses = $this->courses($companyid);
        if ($catalogid && !isset($courses[$catalogid])) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $selected = $catalogid ? [$catalogid => $courses[$catalogid]] : $courses;
        $repo = new progress_repository("viewcertificates");
        $index = 0;
        foreach ($selected as $link => $course) {
            $cmids = array_keys($this->issuer->activities((int)$course->id));
            for ($start = 0;; $start += 25) {
                $batch = $repo->participants($companyid, $link, $classid, $query, $start);
                if (!$batch["records"]) {
                    break;
                }
                $participants = [];
                foreach ($batch["records"] as $participant) {
                    $participants[(int)$participant->id] = $participant;
                }
                foreach ($this->issuer->issues((int)$course->id, array_keys($participants), $cmids, $from, $until) as $issue) {
                    if (!isset($participants[$issue->userid]) || !$this->issuer->permits($issue, (int)$course->id)) {
                        continue;
                    }
                    $checkfile = !$filelimit || ($index >= $fileoffset && $index < $fileoffset + $filelimit);
                    $index++;
                    yield ["userid" => (int)$issue->userid,
                        "row" => $this->row($issue, $participants[$issue->userid], $course, $link, $checkfile)];
                }
                if (count($batch["records"]) < 25) {
                    break;
                }
            }
        }
    }

    /**
     * Revalidate one issue on every detail or file request.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue.
     * @param int $issueid Native issue ID.
     * @return array
     */
    public function detail(int $companyid, int $catalogid, int $issueid): array {
        (new company_access())->require_permission($companyid, "viewcertificates");
        $repo = new progress_repository("viewcertificates");
        $course = $repo->course($companyid, $catalogid);
        $issue = $issueid > 0 && $this->issuer->available() ? $this->issuer->find($issueid, (int)$course->id) : false;
        if (!$issue) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $records = $repo->participants($companyid, $catalogid, 0, "", 0, (int)$issue->userid)["records"];
        if (!$records || !$this->issuer->permits($issue, (int)$course->id)) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        return $this->row($issue, reset($records), $course, $catalogid);
    }

    /**
     * Get the original native file after a fresh authorization.
     *
     * @param int $companyid Company.
     * @param int $catalogid Catalogue.
     * @param int $issueid Issue.
     * @return stored_file
     */
    public function file(int $companyid, int $catalogid, int $issueid): stored_file {
        $this->detail($companyid, $catalogid, $issueid);
        $course = (new progress_repository("viewcertificates"))->course($companyid, $catalogid);
        $issue = $this->issuer->find($issueid, (int)$course->id);
        if (!$issue || !$this->issuer->permits($issue, (int)$course->id)
                || !(new progress_repository("viewcertificates"))->participants(
                    $companyid, $catalogid, 0, "", 0, (int)$issue->userid)["total"]) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $file = $this->issuer->document($issue);
        if (!$file) {
            throw new moodle_exception("certificate_nofile", "koperedashboard_corporate");
        }
        return $file;
    }

    /**
     * Return only display fields, never the verification code or native file path.
     *
     * @param \stdClass $issue Issue.
     * @param \stdClass $participant Participant.
     * @param \stdClass $course Course.
     * @param int $catalogid Catalogue.
     * @param bool $checkfile Whether this row needs a document lookup.
     * @return array
     */
    private function row(\stdClass $issue, \stdClass $participant, \stdClass $course, int $catalogid,
            bool $checkfile = true): array {
        $context = context_course::instance($course->id);
        return ["issueid" => (int)$issue->id, "catalogid" => $catalogid,
            "name" => fullname($participant, has_capability("moodle/site:viewfullnames", $context)),
            "course" => format_string($course->fullname, true, ["context" => $context]),
            "classname" => $participant->classname, "certificate" => format_string($issue->name, true,
                ["context" => \context_module::instance($issue->cmid)]),
            "issued" => userdate($issue->timecreated), "hasfile" => $checkfile && $this->issuer->document($issue) !== null];
    }
}
