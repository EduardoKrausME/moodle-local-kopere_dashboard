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
 * Optional Certificate Beautiful read-only integration.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\certificate;

use context_module;
use koperedashboard_corporate\service\academic_visibility;
use stdClass;
use stored_file;

/**
 * Adapter for the verified native issue schema and File API storage contract.
 */
final class certificatebeautiful_provider implements provider {
    /**
     * Check the installed module, supported API and existing tables.
     *
     * @return bool
     */
    public function available(): bool {
        global $DB;
        $plugin = \core_plugin_manager::instance()->get_plugin_info("mod_certificatebeautiful");
        if (!$plugin || (int)$plugin->versiondb < 2026121000
                || !$DB->record_exists("modules", ["name" => "certificatebeautiful", "visible" => 1])
                || !is_callable(["\\mod_certificatebeautiful\\access_manager", "can_view_issue"])) {
            return false;
        }
        foreach (["certificatebeautiful", "certificatebeautiful_issue", "certificatebeautiful_model"] as $table) {
            if (!$DB->get_manager()->table_exists(new \xmldb_table($table))) {
                return false;
            }
        }
        return true;
    }

    /**
     * Return native report-authorized activities only.
     *
     * @param int $courseid Course.
     * @return array
     */
    public function activities(int $courseid): array {
        if (!$this->available()) {
            return [];
        }
        $result = [];
        foreach (get_fast_modinfo($courseid)->get_instances_of("certificatebeautiful") as $cm) {
            if ($cm->visible && $cm->uservisible && !$cm->deletioninprogress
                    && has_capability("mod/certificatebeautiful:viewreport", context_module::instance($cm->id))) {
                $result[(int)$cm->id] = $cm;
            }
        }
        return $result;
    }

    /**
     * Return a bounded, native issuance stream in stable order.
     *
     * @param int $courseid Course.
     * @param array $userids Participant IDs.
     * @param array $cmids Module IDs.
     * @param int $from Inclusive timestamp.
     * @param int $until Exclusive timestamp.
     * @return iterable
     */
    public function issues(int $courseid, array $userids, array $cmids, int $from, int $until): iterable {
        global $DB;
        if (!$userids || !$cmids || !$this->available()) {
            return;
        }
        [$users, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, "certuser");
        foreach (array_chunk($cmids, 500) as $chunk) {
            [$modules, $cmparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, "certcm");
            $where = "i.userid $users AND i.cmid $modules AND i.timecreated >= :issuedfrom";
            $values = $params + $cmparams + ["issuedfrom" => $from, "nativecourse" => $courseid,
                "modname" => "certificatebeautiful"];
            if ($until) {
                $where .= " AND i.timecreated < :issueduntil";
                $values["issueduntil"] = $until;
            }
            $records = $DB->get_recordset_sql($this->sql() . " AND " . $where .
                " ORDER BY i.userid, i.timecreated DESC, i.id DESC", $values);
            try {
                foreach ($records as $issue) {
                    yield $issue;
                }
            } finally {
                $records->close();
            }
        }
    }

    /**
     * Read a single issue linked to the exact native course and module.
     *
     * @param int $issueid Issue ID.
     * @param int $courseid Course.
     * @return stdClass|false
     */
    public function find(int $issueid, int $courseid) {
        global $DB;
        if (!$this->available()) {
            return false;
        }
        return $DB->get_record_sql($this->sql() . " AND i.id = :issueid",
            ["issueid" => $issueid, "nativecourse" => $courseid, "modname" => "certificatebeautiful"]);
    }

    /**
     * Shared read-only query; ignore orphaned or inconsistent emissions.
     *
     * @return string
     */
    private function sql(): string {
        return "SELECT i.id, i.userid, i.cmid, i.certificatebeautifulid, i.code, i.version, i.timecreated,
                    cb.name, cb.timemodified AS activitymodified, model.timemodified AS modelmodified
            FROM {certificatebeautiful_issue} i JOIN {certificatebeautiful} cb ON cb.id = i.certificatebeautifulid
            JOIN {certificatebeautiful_model} model ON model.id = cb.model
            JOIN {course_modules} cm ON cm.id = i.cmid AND cm.instance = cb.id AND cm.course = cb.course
            JOIN {modules} md ON md.id = cm.module
            WHERE cb.course = :nativecourse AND md.name = :modname AND cm.deletioninprogress = 0 AND i.timecreated > 0";
    }

    /**
     * Check module report permission, native issuer policy and group/availability restrictions.
     *
     * @param stdClass $issue Issue.
     * @param int $courseid Course.
     * @return bool
     */
    public function permits(stdClass $issue, int $courseid): bool {
        global $USER;
        $actor = get_fast_modinfo($courseid)->get_cms();
        $student = get_fast_modinfo($courseid, $issue->userid)->get_cms();
        if (!isset($actor[$issue->cmid], $student[$issue->cmid])
                || $actor[$issue->cmid]->modname !== "certificatebeautiful"
                || (int)$actor[$issue->cmid]->instance !== (int)$issue->certificatebeautifulid
                || $actor[$issue->cmid]->deletioninprogress) {
            return false;
        }
        $context = context_module::instance($issue->cmid);
        return has_capability("mod/certificatebeautiful:viewreport", $context)
            && \mod_certificatebeautiful\access_manager::can_view_issue($issue, $context, (int)$USER->id)
            && (new academic_visibility())->activity($actor[$issue->cmid], $student[$issue->cmid], (int)$issue->userid);
    }

    /**
     * Locate only the current local PDF using the native storage contract.
     *
     * @param stdClass $issue Authorized issue.
     * @return stored_file|null
     */
    public function document(stdClass $issue): ?stored_file {
        if ((int)$issue->version !== (int)$issue->activitymodified || empty($issue->code)
                || clean_param($issue->code, PARAM_FILE) !== $issue->code) {
            return null;
        }
        $context = context_module::instance($issue->cmid);
        $file = get_file_storage()->get_file($context->id, "mod_certificatebeautiful", "certificate",
            $issue->userid, "/", $issue->code . ".pdf");
        if (!$file || $file->is_directory() || $file->is_external_file() || !$file->get_filesize()
                || $file->get_mimetype() !== "application/pdf" || $file->get_timecreated() <= (int)$issue->modelmodified) {
            return null;
        }
        return $file;
    }
}
