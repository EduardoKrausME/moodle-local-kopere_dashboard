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
 * Privacy erasure of verified dedicated cohort memberships.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\privacy;

/**
 * Remove only active corporate links in exact owned cohorts without enrolment synchronization.
 */
final class membership_erasure {
    /**
     * Detach approved corporate cohort memberships under the company lock.
     *
     * @param array|null $userids Approved users, null for all.
     */
    public static function erase(?array $userids): void {
        global $DB, $CFG;
        if ($userids === []) {
            return;
        }
        require_once($CFG->dirroot . "/cohort/lib.php");
        $where = "m.status = 1";
        $params = ["component" => "koperedashboard_corporate", "contextid" => \context_system::instance()->id];
        if ($userids !== null) {
            [$in, $values] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, "cohortuser");
            $where .= " AND m.userid " . $in;
            $params += $values;
        }
        $records = $DB->get_recordset_sql("SELECT m.id, m.userid, c.id AS companyid, ch.id AS cohortid, ch.idnumber
            FROM {koperedashboard_corp_member} m JOIN {koperedashboard_corp_company} c ON c.id = m.companyid
            JOIN {cohort} ch ON ch.id = c.cohortid
            WHERE ch.component = :component AND ch.contextid = :contextid AND " . $where . " ORDER BY m.id", $params);
        try {
            foreach ($records as $record) {
                if ($record->idnumber !== "corporate-" . $record->companyid
                        || $DB->record_exists("enrol", ["enrol" => "cohort", "customint1" => $record->cohortid])) {
                    // Leave ambiguous or externally synchronized records to native privacy processing.
                    continue;
                }
                if ($DB->record_exists("cohort_members", ["cohortid" => $record->cohortid, "userid" => $record->userid])) {
                    cohort_remove_member($record->cohortid, $record->userid);
                }
            }
        } finally {
            $records->close();
        }
    }
}
