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
 * Authorized opt-in notification settings.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use context_system;
use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\notification\rules;
use local_kopere_dashboard\audit\manager;
use moodle_exception;
use stdClass;

/**
 * Persist opt-in settings under the same lock as company access changes.
 */
final class notification_configuration {
    /**
     * Require permission to configure this specific rule.
     *
     * @param int $companyid Company.
     * @param string $key Rule.
     */
    public function require_rule(int $companyid, string $key): void {
        $access = new company_access();
        $access->require_permission($companyid, "managenotifications");
        $access->require_permission($companyid, rules::get($key)[0]);
    }

    /**
     * Read one authorized rule or its disabled default.
     *
     * @param int $companyid Company.
     * @param string $key Rule.
     * @return stdClass
     */
    public function get(int $companyid, string $key): stdClass {
        global $DB;
        $this->require_rule($companyid, $key);
        [, $audience, $threshold, $interval] = rules::get($key);
        return $DB->get_record("koperedashboard_corp_notify", ["companyid" => $companyid, "rulekey" => $key])
            ?: (object)["companyid" => $companyid, "rulekey" => $key, "enabled" => 0, "audience" => $audience,
                "threshold" => $threshold, "intervaldays" => $interval, "timemodified" => 0];
    }

    /**
     * Save one explicit rule. A stale editing form cannot overwrite newer configuration.
     *
     * @param int $companyid Company.
     * @param string $key Rule.
     * @param stdClass $data Submitted values.
     * @return int
     */
    public function save(int $companyid, string $key, stdClass $data): int {
        global $DB, $USER;
        $this->require_rule($companyid, $key);
        $values = rules::normalize($key, (int)$data->enabled, $data->audience,
            (int)$data->threshold, (int)$data->intervaldays);
        return (new member_service())->locked(function() use ($DB, $USER, $companyid, $key, $data, $values) {
            $this->require_rule($companyid, $key);
            $old = $this->get($companyid, $key);
            if ((int)$old->timemodified !== (int)$data->timemodified) {
                throw new moodle_exception("notification_changed", "koperedashboard_corporate");
            }
            if ($values["enabled"] && !$DB->record_exists("koperedashboard_corp_company", ["id" => $companyid, "status" => 1])) {
                throw new moodle_exception("accessdenied", "koperedashboard_corporate");
            }
            $now = time();
            $record = (object)($values + ["companyid" => $companyid, "rulekey" => $key,
                "ownerid" => $USER->id, "cursorid" => 0, "lastscan" => 0,
                "timemodified" => max($now, (int)$old->timemodified + 1)]);
            if (empty($old->id)) {
                $record->timecreated = $now;
                $id = (int)$DB->insert_record("koperedashboard_corp_notify", $record);
            } else {
                $id = (int)$old->id;
                $record->id = $id;
                $DB->update_record("koperedashboard_corp_notify", $record);
            }
            manager::log("koperedashboard_corporate", "notification_rule_changed", "koperedashboard_corp_notify", $id,
                "", context_system::instance()->id, ["companyid" => $companyid, "rulekey" => $key, "enabled" => $record->enabled]);
            \koperedashboard_corporate\event\notification_rule_changed::create([
                "context" => context_system::instance(), "objectid" => $id,
                "other" => ["companyid" => $companyid, "rulekey" => $key],
            ])->trigger();
            return $id;
        });
    }
}
