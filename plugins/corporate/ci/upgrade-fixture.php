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
 * Historical database preservation fixture for disposable CI sites.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();
if (PHP_SAPI !== "cli" || !defined("CLI_SCRIPT") || $argc !== 5 || !getenv("GITHUB_ACTIONS")) {
    exit(1);
}
if ($CFG->wwwroot !== "http://localhost/moodle") {
    throw new \RuntimeException("Expected an isolated CI site.");
}
$mode = $argv[3];
$file = $argv[4];
if ($mode === "seed") {
    \core\session\manager::set_user(get_admin());
    $now = time();
    $rows = [];
    if ($DB->get_manager()->table_exists(new xmldb_table("koperedashboard_corp_company"))) {
        require_once($CFG->dirroot . "/course/lib.php");
        $course = create_course((object)["fullname" => "CI course", "shortname" => "CI-course", "category" => 1]);
        $company = $DB->insert_record("koperedashboard_corp_company", (object)["name" => "CI company",
            "idnumber" => "CI-company", "status" => 1, "timecreated" => $now, "timemodified" => $now]);
        $catalog = $DB->insert_record("koperedashboard_corp_course", (object)["companyid" => $company,
            "courseid" => $course->id, "status" => 1, "timecreated" => $now, "timemodified" => $now]);
        $lot = $DB->insert_record("koperedashboard_corp_license", (object)["companyid" => $company,
            "catalogid" => $catalog, "quantity" => 7, "unlimited" => 0, "reusable" => 1, "status" => 1,
            "revision" => 1, "validfrom" => $now, "validuntil" => $now + DAYSECS, "timecreated" => $now,
            "timemodified" => $now]);
        $rows = ["course" => $course->id, "koperedashboard_corp_company" => $company,
            "koperedashboard_corp_course" => $catalog, "koperedashboard_corp_license" => $lot];
        set_config("enabled", 1, "koperedashboard_corporate");
        set_config("enrol_plugins_enabled",
            implode(",", array_unique(array_merge(array_keys(enrol_get_plugins(true)), ["self"]))));
        require_once($CFG->dirroot . "/user/lib.php");
        $userid = user_create_user((object)["username" => "ci-student", "firstname" => "CI",
            "lastname" => "Student", "email" => "student@example.invalid", "auth" => "manual",
            "confirmed" => 1, "password" => "FixtureOnly-42!"]);
        $classes = new \koperedashboard_corporate\service\class_service();
        $class = $classes->save((int)$company, (int)$catalog, 0, (object)["name" => "CI class",
            "idnumber" => "CI-class", "description" => "", "capacity" => 5,
            "timestart" => 0, "timeend" => 0, "status" => 1], 0);
        (new \koperedashboard_corporate\service\member_service())->set_active((int)$company, (int)$userid, true);
        $enrol = new \koperedashboard_corporate\service\enrolment_service();
        $enrol->confirm($enrol->plan((int)$company, (int)$catalog, $class, [(int)$userid], "enrol"));
        $binding = $DB->get_record("koperedashboard_corp_enrol",
            ["companyid" => $company, "userid" => $userid], "*", MUST_EXIST);
        $group = $DB->get_record("groups_members", ["component" => "koperedashboard_corporate",
            "itemid" => $binding->id], "*", MUST_EXIST);
        $rows += ["koperedashboard_corp_member" => $DB->get_field("koperedashboard_corp_member", "id",
                ["companyid" => $company, "userid" => $userid], MUST_EXIST),
            "koperedashboard_corp_class" => $class, "koperedashboard_corp_enrol" => $binding->id,
            "koperedashboard_corp_alloc" => $binding->allocid, "user_enrolments" => $binding->ueid,
            "groups_members" => $group->id];
        if ($DB->get_manager()->table_exists(new xmldb_table("koperedashboard_corp_offer"))) {
            $commercial = new \koperedashboard_corporate\service\commercial_service();
            $offer = $commercial->save_offer((int)$company, (int)$catalog, (object)["currency" => "BRL",
                "price" => "49.90", "minquantity" => 1, "maxquantity" => 10, "validdays" => 365,
                "reusable" => 1, "status" => 1], 0);
            $order = $commercial->request((int)$company, (int)$catalog, 2, 1, bin2hex(random_bytes(32)));
            $rows += ["koperedashboard_corp_offer" => $offer, "koperedashboard_corp_order" => $order];
        }

    }
    if ($DB->get_manager()->table_exists(new xmldb_table("local_kopere_pay_enrollment"))) {
        $id = $DB->insert_record("local_kopere_pay_enrollment", (object)["userid" => get_admin()->id,
            "course" => "CI-legacy", "value" => "49.90", "method" => "fixture", "status" => "pending",
            "lasttime" => $now]);
        $rows["local_kopere_pay_enrollment"] = $id;
    }
    if (!$rows) {
        throw new \RuntimeException("No historical fixtures were installed.");
    }
    $snapshot = [];
    foreach ($rows as $table => $id) {
        $snapshot[$table] = $DB->get_record($table, ["id" => $id], "*", MUST_EXIST);
    }
    file_put_contents($file, json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
} else if ($mode === "verify") {
    $snapshot = json_decode(file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);
    foreach ($snapshot as $table => $before) {
        $after = (array)$DB->get_record($table, ["id" => $before["id"]], "*", MUST_EXIST);
        foreach ($before as $field => $value) {
            // Core invalidates the course cache during upgrades. Its revision may advance,
            // but all other persisted values must remain identical.
            if ($table === "course" && $field === "cacherev") {
                if (!array_key_exists($field, $after) || (int)$after[$field] < (int)$value) {
                    throw new \RuntimeException("Course cache revision regressed.");
                }
                continue;
            }
            if (!array_key_exists($field, $after) || $after[$field] !== $value) {
                throw new \RuntimeException("Historical record changed: " . $table . "." . $field);
            }
        }
    }
    echo "Verified " . count($snapshot) . " historical records.\n";
} else if ($mode === "schema") {
    $xml = new xmldb_file($file);
    if (!$xml->loadXMLStructure()) {
        throw new \RuntimeException("Invalid install.xml.");
    }
    // Check the component schema, excluding tables belonging to other installed components.
    $errors = $DB->get_manager()->check_database_schema($xml->getStructure(), ["extratables" => false]);
    if ($errors) {
        throw new \RuntimeException(json_encode($errors, JSON_THROW_ON_ERROR));
    }
    echo "Component schema matches install.xml.\n";
} else {
    exit(1);
}
