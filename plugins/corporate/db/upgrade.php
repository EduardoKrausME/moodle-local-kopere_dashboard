<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Upgrade corporate management schema.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the corporate subplugin.
 *
 * @param int $oldversion Installed version.
 * @return bool
 */
function xmldb_koperedashboard_corporate_upgrade($oldversion) {
    global $DB;
    if ($oldversion < 2026121101) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table("koperedashboard_corp_company");
        $field = new xmldb_field("contactuserid", XMLDB_TYPE_INTEGER, "10", null, null, null, null, "status");
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
            $key = new xmldb_key("contactuserfk", XMLDB_KEY_FOREIGN, ["contactuserid"], "user", ["id"]);
            $dbman->add_key($table, $key);
        }
        upgrade_plugin_savepoint(true, 2026121101, "koperedashboard", "corporate");
    }

    if ($oldversion < 2026121103) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table("koperedashboard_corp_invite");
        $table->add_field("id", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field("companyid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("userid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("tokenhash", XMLDB_TYPE_CHAR, "64", null, XMLDB_NOTNULL, null, null);
        $table->add_field("status", XMLDB_TYPE_INTEGER, "1", null, XMLDB_NOTNULL, null, "0");
        $table->add_field("timecreated", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("timeexpires", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("timemodified", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_key("primary", XMLDB_KEY_PRIMARY, ["id"]);
        $table->add_key("companyfk", XMLDB_KEY_FOREIGN, ["companyid"], "koperedashboard_corp_company", ["id"]);
        $table->add_key("userfk", XMLDB_KEY_FOREIGN, ["userid"], "user", ["id"]);
        $table->add_index("tokenuniq", XMLDB_INDEX_UNIQUE, ["tokenhash"]);
        $table->add_index("companystatus", XMLDB_INDEX_NOTUNIQUE, ["companyid", "status"]);
        $table->add_index("userstatus", XMLDB_INDEX_NOTUNIQUE, ["userid", "status"]);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026121103, "koperedashboard", "corporate");
    }

    if ($oldversion < 2026121104) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table("koperedashboard_corp_course");
        $table->add_field("id", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field("companyid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("courseid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("status", XMLDB_TYPE_INTEGER, "1", null, XMLDB_NOTNULL, null, "1");
        $table->add_field("timecreated", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("timemodified", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_key("primary", XMLDB_KEY_PRIMARY, ["id"]);
        $table->add_key("companyfk", XMLDB_KEY_FOREIGN, ["companyid"], "koperedashboard_corp_company", ["id"]);
        $table->add_key("coursefk", XMLDB_KEY_FOREIGN, ["courseid"], "course", ["id"]);
        $table->add_index("companycourseuniq", XMLDB_INDEX_UNIQUE, ["companyid", "courseid"]);
        $table->add_index("companystatus", XMLDB_INDEX_NOTUNIQUE, ["companyid", "status"]);
        $table->add_index("coursestatus", XMLDB_INDEX_NOTUNIQUE, ["courseid", "status"]);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026121104, "koperedashboard", "corporate");
    }
    return true;
}
