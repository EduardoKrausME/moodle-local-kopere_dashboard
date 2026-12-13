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
 * Bounded native CSV preview and import.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use context_system;
use koperedashboard_corporate\access\company_access;
use moodle_exception;

/**
 * Strict import with preview, identity matching and atomic revalidation.
 */
final class import_service {
    /**
     * Require global account association privileges.
     *
     * @param int $companyid Company identifier.
     */
    public function require_import(int $companyid): void {
        $access = new company_access();
        $access->require_permission($companyid, "manageusers");
        if (!$access->is_global_manager()) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
    }

    /**
     * Read UTF-8 comma-separated data through the Moodle CSV reader.
     *
     * @param int $companyid Company identifier.
     * @param string $content CSV contents.
     * @return array
     */
    public function parse(int $companyid, string $content): array {
        global $CFG;
        $this->require_import($companyid);
        if ($content === "" || strlen($content) > 262144 || !preg_match("//u", $content)) {
            throw new moodle_exception("invalidcsv", "koperedashboard_corporate");
        }
        require_once($CFG->libdir . "/csvlib.class.php");
        $reader = new \csv_import_reader(\csv_import_reader::get_new_iid("corporate"), "corporate");
        try {
            if ($reader->load_csv_content($content, "UTF-8", "comma") < 1
                    || $reader->get_columns() !== ["username", "firstname", "lastname", "email"]) {
                throw new moodle_exception("invalidcsv", "koperedashboard_corporate");
            }
            $reader->init();
            $rows = [];
            while ($line = $reader->next()) {
                if (count($line) !== 4 || count($rows) >= 100) {
                    throw new moodle_exception("invalidcsv", "koperedashboard_corporate");
                }
                $rows[] = array_combine(["username", "firstname", "lastname", "email"], array_map("trim", $line));
            }
            return $rows;
        } finally {
            $reader->close();
            $reader->cleanup();
        }
    }

    /**
     * Resolve identities without modifying existing accounts.
     *
     * @param int $companyid Company identifier.
     * @param array $rows Parsed rows.
     * @return array
     */
    public function plan(int $companyid, array $rows): array {
        global $CFG, $DB;
        $this->require_import($companyid);
        if (!$rows || count($rows) > 100) {
            throw new moodle_exception("invalidcsv", "koperedashboard_corporate");
        }
        $result = [];
        $names = [];
        $emails = [];
        foreach ($rows as $row) {
            if (!is_array($row) || array_keys($row) !== ["username", "firstname", "lastname", "email"]
                    || count(array_filter($row, "is_string")) !== 4) {
                throw new moodle_exception("invalidcsv", "koperedashboard_corporate");
            }
            $username = $row["username"];
            $email = \core_text::strtolower($row["email"]);
            $action = "create";
            $userid = 0;
            if ($username === "" || \core_text::strlen($username) > 100
                    || clean_param($username, PARAM_USERNAME) !== $username || !validate_email($email)
                    || trim(clean_param($row["firstname"], PARAM_TEXT)) === ""
                    || trim(clean_param($row["lastname"], PARAM_TEXT)) === "" || isset($names[$username])
                    || isset($emails[$email]) || \core_text::strlen($row["firstname"]) > 100
                    || \core_text::strlen($row["lastname"]) > 100 || \core_text::strlen($email) > 100) {
                $action = "error";
            } else {
                $user = $DB->get_record("user", ["username" => $username, "mnethostid" => $CFG->mnet_localhost_id]);
                $matches = $DB->get_records_sql("SELECT id FROM {user} WHERE deleted = 0 AND "
                    . $DB->sql_equal("email", ":email", false), ["email" => $email], 0, 2);
                if ($user) {
                    if ($user->deleted || $user->suspended || !$user->confirmed || isguestuser($user->id)
                            || is_siteadmin($user->id) || count($matches) !== 1 || !isset($matches[$user->id])) {
                        $action = "error";
                    } else {
                        $action = "associate";
                        $userid = (int)$user->id;
                    }
                } else if ($matches || !has_capability("moodle/user:create", context_system::instance())) {
                    $action = "error";
                }
            }
            $names[$username] = true;
            $emails[$email] = true;
            $result[] = ["row" => $row, "action" => $action, "userid" => $userid];
        }
        return $result;
    }

    /**
     * Revalidate the exact preview under lock and apply all rows or none.
     *
     * @param int $companyid Company identifier.
     * @param array $preview Previously approved plan.
     */
    public function execute(int $companyid, array $preview): void {
        $members = new member_service();
        $members->locked(function() use ($members, $companyid, $preview) {
            $current = $this->plan($companyid, array_column($preview, "row"));
            if ($current !== $preview || in_array("error", array_column($current, "action"), true)) {
                throw new moodle_exception("previewchanged", "koperedashboard_corporate");
            }
            foreach ($current as $item) {
                if ($item["action"] === "create") {
                    $members->create_checked($companyid, (object)$item["row"]);
                } else {
                    $members->apply($companyid, $item["userid"], true);
                }
            }
        });
    }
}
