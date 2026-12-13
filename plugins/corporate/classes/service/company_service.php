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
 * Company administration business rules.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use context_system;
use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\customfield\company_handler;
use koperedashboard_corporate\repository\company_repository;
use local_kopere_dashboard\audit\manager as audit_manager;
use moodle_exception;
use stdClass;

/**
 * Corporate company mutations, serialized and authorized before writing.
 */
final class company_service {
    /**
     * Return canonical identifier and validate all submitted fields.
     *
     * @param array $data Submitted data.
     * @param int $id Company identifier.
     * @return array
     */
    public function validate(array $data, int $id = 0): array {
        global $DB;
        $access = new company_access();
        if ($id) {
            $access->require_permission($id, "managecompanies");
        } else {
            $access->require_create();
        }
        $errors = [];
        if ($id && !$access->is_global_manager()) {
            $current = (new company_repository())->get($id);
            if (isset($data["idnumber"]) && $data["idnumber"] !== $current->idnumber) {
                $errors["idnumber"] = get_string("globalfield", "koperedashboard_corporate");
            }
            if (isset($data["contactuserid"]) && (int)$data["contactuserid"] !== (int)$current->contactuserid) {
                $errors["contactuserid"] = get_string("globalfield", "koperedashboard_corporate");
            }
            $data["idnumber"] = $current->idnumber;
            $data["contactuserid"] = $current->contactuserid;
        }
        $code = strtoupper(trim((string)($data["idnumber"] ?? "")));
        if (!preg_match("/^[A-Z0-9][A-Z0-9._-]{0,99}$/D", $code)) {
            $errors["idnumber"] = get_string("invalididnumber", "koperedashboard_corporate");
        } else if ($access->is_global_manager() && $DB->record_exists_sql(
            "SELECT id FROM {koperedashboard_corp_company}
              WHERE " . $DB->sql_equal("idnumber", ":code", false) . " AND id <> :id",
            ["code" => $code, "id" => $id]
        )) {
            $errors["idnumber"] = get_string("duplicateidnumber", "koperedashboard_corporate");
        }
        if (trim(clean_param((string)($data["name"] ?? ""), PARAM_TEXT)) === ""
                || \core_text::strlen((string)$data["name"]) > 255) {
            $errors["name"] = get_string("invalidfield", "koperedashboard_corporate");
        }
        $country = (string)($data["country"] ?? "");
        if ($country !== "" && !array_key_exists($country, get_string_manager()->get_list_of_countries())) {
            $errors["country"] = get_string("invalidfield", "koperedashboard_corporate");
        }
        foreach (["taxid" => 64, "email" => 254, "phone" => 50, "city" => 120, "postcode" => 20] as $field => $length) {
            if (\core_text::strlen((string)($data[$field] ?? "")) > $length) {
                $errors[$field] = get_string("invalidfield", "koperedashboard_corporate");
            }
        }
        if (!empty($data["email"]) && !validate_email($data["email"])) {
            $errors["email"] = get_string("invalidfield", "koperedashboard_corporate");
        }
        $contact = (int)($data["contactuserid"] ?? 0);
        if ($contact && !$DB->record_exists("user", ["id" => $contact, "deleted" => 0])) {
            $errors["contactuserid"] = get_string("invalidcontact", "koperedashboard_corporate");
        }
        return $errors;
    }

    /**
     * Create or update a company, including native custom fields and logo.
     *
     * @param stdClass $data Validated form data.
     * @param int $id Trusted company identifier from the controller.
     * @return int
     */
    public function save(stdClass $data, int $id = 0): int {
        global $DB;
        $access = new company_access();
        if ($id) {
            $access->require_permission($id, "managecompanies");
        } else {
            $access->require_create();
        }
        $lock = \core\lock\lock_config::get_lock_factory("koperedashboard_corporate")->get_lock("companies", 10);
        if (!$lock) {
            throw new moodle_exception("operationbusy", "koperedashboard_corporate");
        }
        try {
            if ($id) {
                $access->require_permission($id, "managecompanies");
            } else {
                $access->require_create();
            }
            $errors = $this->validate((array)$data, $id);
            if ($errors) {
                throw new moodle_exception("invalidfield", "koperedashboard_corporate");
            }
            $transaction = $DB->start_delegated_transaction();
            try {
                $record = new stdClass();
                foreach (["name", "taxid", "country", "email", "phone", "address", "city", "postcode"] as $field) {
                    $record->$field = trim(clean_param((string)($data->$field ?? ""), PARAM_TEXT));
                }
                if ($id && !$access->is_global_manager()) {
                    $current = (new company_repository())->get($id);
                    $record->idnumber = $current->idnumber;
                    $record->contactuserid = $current->contactuserid;
                } else {
                    $record->idnumber = strtoupper(trim($data->idnumber));
                    $record->contactuserid = empty($data->contactuserid) ? null : (int)$data->contactuserid;
                }
                $record->timemodified = time();
                $isnew = !$id;
                $changedfields = [];
                if (!$isnew) {
                    $previous = (new company_repository())->get($id);
                    foreach ((array)$record as $field => $value) {
                        if ($field !== "timemodified" && (string)$previous->$field !== (string)$value) {
                            $changedfields[] = $field;
                        }
                    }
                }
                if ($isnew) {
                    $record->status = company_repository::ACTIVE;
                    $record->timecreated = time();
                    $id = $DB->insert_record("koperedashboard_corp_company", $record);
                } else {
                    $record->id = $id;
                    $DB->update_record("koperedashboard_corp_company", $record);
                }
                $data->id = $id;
                company_handler::create()->instance_form_save($data, $isnew);
                if (isset($data->logo)) {
                    company_logo::save($id, (int)$data->logo);
                }
                $this->record_change($id, $isnew ? "created" : "updated", $changedfields);
                $transaction->allow_commit();
            } catch (\Throwable $exception) {
                $transaction->rollback($exception);
            }
            return $id;
        } finally {
            $lock->release();
        }
    }

    /**
     * Activate or deactivate a company without modifying academic data.
     *
     * @param int $id Company identifier.
     * @param bool $active Desired state.
     */
    public function set_active(int $id, bool $active): void {
        global $DB;
        $access = new company_access();
        $access->require_create();
        $access->require_permission($id, "managecompanies");
        $lock = \core\lock\lock_config::get_lock_factory("koperedashboard_corporate")->get_lock("companies", 10);
        if (!$lock) {
            throw new moodle_exception("operationbusy", "koperedashboard_corporate");
        }
        try {
            $access->require_create();
            $access->require_permission($id, "managecompanies");
            $transaction = $DB->start_delegated_transaction();
            try {
                $record = (new company_repository())->get($id);
                if ((int)$record->status !== (int)$active) {
                    $DB->update_record("koperedashboard_corp_company", (object)[
                        "id" => $id,
                        "status" => (int)$active,
                        "timemodified" => time(),
                    ]);
                    $this->record_change($id, $active ? "activated" : "deactivated");
                }
                $transaction->allow_commit();
            } catch (\Throwable $exception) {
                $transaction->rollback($exception);
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Record the event and audit reference without logging contact details.
     *
     * @param int $id Company identifier.
     * @param string $action Supported action.
     * @param array $changedfields Names of modified fields, never their values.
     */
    private function record_change(int $id, string $action, array $changedfields = []): void {
        $context = context_system::instance();
        $classes = [
            "created" => \koperedashboard_corporate\event\company_created::class,
            "updated" => \koperedashboard_corporate\event\company_updated::class,
            "activated" => \koperedashboard_corporate\event\company_activated::class,
            "deactivated" => \koperedashboard_corporate\event\company_deactivated::class,
        ];
        $event = $classes[$action]::create(["context" => $context, "objectid" => $id]);
        $event->trigger();
        audit_manager::log("koperedashboard_corporate", "company_" . $action,
            "koperedashboard_corp_company", $id, "", $context->id, ["companyid" => $id, "changedfields" => $changedfields]);
    }
}
