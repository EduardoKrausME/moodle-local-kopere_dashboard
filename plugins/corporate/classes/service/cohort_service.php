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
 * Owned company cohort projection.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use context_system;
use moodle_exception;
use stdClass;

/**
 * Maintain only dedicated cohorts created by this component.
 */
final class cohort_service {
    /**
     * Get or create the company-owned cohort. Caller holds the companies lock.
     *
     * @param stdClass $company Company record.
     * @return int
     */
    public function ensure(stdClass $company): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . "/cohort/lib.php");
        if ($company->cohortid) {
            $cohort = $DB->get_record("cohort", ["id" => $company->cohortid]);
            if (!$cohort || $cohort->component !== "koperedashboard_corporate"
                    || (int)$cohort->contextid !== (int)context_system::instance()->id
                    || $cohort->idnumber !== "corporate-" . $company->id) {
                throw new moodle_exception("cohortconflict", "koperedashboard_corporate");
            }
            return (int)$cohort->id;
        }
        $code = "corporate-" . $company->id;
        if ($DB->record_exists("cohort", ["idnumber" => $code, "contextid" => context_system::instance()->id])) {
            throw new moodle_exception("cohortconflict", "koperedashboard_corporate");
        }
        $id = cohort_add_cohort((object)[
            "contextid" => context_system::instance()->id,
            "name" => $company->name,
            "idnumber" => $code,
            "component" => "koperedashboard_corporate",
            "visible" => 0,
        ]);
        $DB->set_field("koperedashboard_corp_company", "cohortid", $id, ["id" => $company->id]);
        return (int)$id;
    }

    /**
     * Refuse changes to cohorts with native enrolment synchronization.
     *
     * @param int $cohortid Cohort identifier.
     */
    public function require_safe(int $cohortid): void {
        global $DB;
        if ($DB->record_exists("enrol", ["enrol" => "cohort", "customint1" => $cohortid])) {
            throw new moodle_exception("cohortenrolblocked", "koperedashboard_corporate");
        }
    }

    /**
     * Synchronize one membership after verifying enrolment dependencies.
     *
     * @param int $cohortid Owned cohort identifier.
     * @param int $userid Member identifier.
     * @param bool $active Desired state.
     */
    public function synchronize(int $cohortid, int $userid, bool $active): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . "/cohort/lib.php");
        $exists = $DB->record_exists("cohort_members", ["cohortid" => $cohortid, "userid" => $userid]);
        if ($exists === $active) {
            return;
        }
        $this->require_safe($cohortid);
        if ($active) {
            cohort_add_member($cohortid, $userid);
        } else {
            cohort_remove_member($cohortid, $userid);
        }
    }
}
