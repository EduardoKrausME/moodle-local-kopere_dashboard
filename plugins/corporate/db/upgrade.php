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

    if ($oldversion < 2026121105) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table("koperedashboard_corp_license");
        $table->add_field("id", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field("companyid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("catalogid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("quantity", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, "0");
        $table->add_field("unlimited", XMLDB_TYPE_INTEGER, "1", null, XMLDB_NOTNULL, null, "0");
        $table->add_field("reusable", XMLDB_TYPE_INTEGER, "1", null, XMLDB_NOTNULL, null, "0");
        $table->add_field("validfrom", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, "0");
        $table->add_field("validuntil", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, "0");
        $table->add_field("status", XMLDB_TYPE_INTEGER, "1", null, XMLDB_NOTNULL, null, "1");
        $table->add_field("revision", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, "1");
        $table->add_field("timecreated", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("timemodified", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_key("primary", XMLDB_KEY_PRIMARY, ["id"]);
        $table->add_key("companyfk", XMLDB_KEY_FOREIGN, ["companyid"], "koperedashboard_corp_company", ["id"]);
        $table->add_key("catalogfk", XMLDB_KEY_FOREIGN, ["catalogid"], "koperedashboard_corp_course", ["id"]);
        $table->add_index("companystatus", XMLDB_INDEX_NOTUNIQUE, ["companyid", "status"]);
        $table->add_index("catalogstatus", XMLDB_INDEX_NOTUNIQUE, ["catalogid", "status"]);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table("koperedashboard_corp_alloc");
        $table->add_field("id", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field("licenseid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("requestkey", XMLDB_TYPE_CHAR, "64", null, XMLDB_NOTNULL, null, null);
        $table->add_field("units", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, "1");
        $table->add_field("status", XMLDB_TYPE_INTEGER, "1", null, XMLDB_NOTNULL, null, "1");
        $table->add_field("timecreated", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("timemodified", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_key("primary", XMLDB_KEY_PRIMARY, ["id"]);
        $table->add_key("licensefk", XMLDB_KEY_FOREIGN, ["licenseid"], "koperedashboard_corp_license", ["id"]);
        $table->add_index("requestuniq", XMLDB_INDEX_UNIQUE, ["licenseid", "requestkey"]);
        $table->add_index("licensestatus", XMLDB_INDEX_NOTUNIQUE, ["licenseid", "status"]);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table("koperedashboard_corp_ledger");
        $table->add_field("id", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field("companyid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("licenseid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("requestkey", XMLDB_TYPE_CHAR, "64", null, XMLDB_NOTNULL, null, null);
        $table->add_field("fingerprint", XMLDB_TYPE_CHAR, "64", null, XMLDB_NOTNULL, null, null);
        $table->add_field("action", XMLDB_TYPE_CHAR, "20", null, XMLDB_NOTNULL, null, null);
        $table->add_field("beforedata", XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field("afterdata", XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field("timecreated", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_key("primary", XMLDB_KEY_PRIMARY, ["id"]);
        $table->add_key("companyfk", XMLDB_KEY_FOREIGN, ["companyid"], "koperedashboard_corp_company", ["id"]);
        $table->add_key("licensefk", XMLDB_KEY_FOREIGN, ["licenseid"], "koperedashboard_corp_license", ["id"]);
        $table->add_index("requestuniq", XMLDB_INDEX_UNIQUE, ["companyid", "requestkey"]);
        $table->add_index("licensetime", XMLDB_INDEX_NOTUNIQUE, ["licenseid", "timecreated"]);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026121105, "koperedashboard", "corporate");
    }

    if ($oldversion < 2026121106) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table("koperedashboard_corp_class");
        $table->add_field("id", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field("companyid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("catalogid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("groupid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("groupmarker", XMLDB_TYPE_CHAR, "100", null, XMLDB_NOTNULL, null, null);
        $table->add_field("name", XMLDB_TYPE_CHAR, "160", null, XMLDB_NOTNULL, null, null);
        $table->add_field("idnumber", XMLDB_TYPE_CHAR, "40", null, XMLDB_NOTNULL, null, null);
        $table->add_field("description", XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field("capacity", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, "0");
        $table->add_field("timestart", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, "0");
        $table->add_field("timeend", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, "0");
        $table->add_field("status", XMLDB_TYPE_INTEGER, "1", null, XMLDB_NOTNULL, null, "1");
        $table->add_field("revision", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, "1");
        $table->add_field("timecreated", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("timemodified", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_key("primary", XMLDB_KEY_PRIMARY, ["id"]);
        $table->add_key("companyfk", XMLDB_KEY_FOREIGN, ["companyid"], "koperedashboard_corp_company", ["id"]);
        $table->add_key("catalogfk", XMLDB_KEY_FOREIGN, ["catalogid"], "koperedashboard_corp_course", ["id"]);
        $table->add_key("groupfk", XMLDB_KEY_FOREIGN, ["groupid"], "groups", ["id"]);
        $table->add_index("companycodeuniq", XMLDB_INDEX_UNIQUE, ["companyid", "catalogid", "idnumber"]);
        $table->add_index("groupuniq", XMLDB_INDEX_UNIQUE, ["groupid"]);
        $table->add_index("markeruniq", XMLDB_INDEX_UNIQUE, ["groupmarker"]);
        $table->add_index("companystatus", XMLDB_INDEX_NOTUNIQUE, ["companyid", "status"]);
        $table->add_index("catalogstatus", XMLDB_INDEX_NOTUNIQUE, ["catalogid", "status"]);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026121106, "koperedashboard", "corporate");
    }

    if ($oldversion < 2026121107) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table("koperedashboard_corp_alloc");
        $field = new xmldb_field("userid", XMLDB_TYPE_INTEGER, "10", null, null, null, null, "licenseid");
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $index = new xmldb_index("useridx", XMLDB_INDEX_NOTUNIQUE, ["userid"]);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        $table = new xmldb_table("koperedashboard_corp_enrolinst");
        $table->add_field("id", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field("companyid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("catalogid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("enrolid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("marker", XMLDB_TYPE_CHAR, "80", null, XMLDB_NOTNULL, null, null);
        $table->add_field("roleid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("timecreated", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_key("primary", XMLDB_KEY_PRIMARY, ["id"]);
        $table->add_key("companyfk", XMLDB_KEY_FOREIGN, ["companyid"], "koperedashboard_corp_company", ["id"]);
        $table->add_key("catalogfk", XMLDB_KEY_FOREIGN, ["catalogid"], "koperedashboard_corp_course", ["id"]);
        $table->add_index("cataloguniq", XMLDB_INDEX_UNIQUE, ["catalogid"]);
        $table->add_index("enroluniq", XMLDB_INDEX_UNIQUE, ["enrolid"]);
        $table->add_index("markeruniq", XMLDB_INDEX_UNIQUE, ["marker"]);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table("koperedashboard_corp_enrol");
        $table->add_field("id", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field("companyid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("catalogid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("userid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("classid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("allocid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("instanceid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("ueid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("status", XMLDB_TYPE_INTEGER, "1", null, XMLDB_NOTNULL, null, "1");
        $table->add_field("revision", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, "1");
        $table->add_field("timecreated", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("timemodified", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_key("primary", XMLDB_KEY_PRIMARY, ["id"]);
        $table->add_key("companyfk", XMLDB_KEY_FOREIGN, ["companyid"], "koperedashboard_corp_company", ["id"]);
        $table->add_key("catalogfk", XMLDB_KEY_FOREIGN, ["catalogid"], "koperedashboard_corp_course", ["id"]);
        $table->add_key("classfk", XMLDB_KEY_FOREIGN, ["classid"], "koperedashboard_corp_class", ["id"]);
        $table->add_key("allocfk", XMLDB_KEY_FOREIGN, ["allocid"], "koperedashboard_corp_alloc", ["id"]);
        $table->add_key("instancefk", XMLDB_KEY_FOREIGN, ["instanceid"], "koperedashboard_corp_enrolinst", ["id"]);
        $table->add_index("cataloguseruniq", XMLDB_INDEX_UNIQUE, ["catalogid", "userid"]);
        $table->add_index("ueuniq", XMLDB_INDEX_UNIQUE, ["ueid"]);
        $table->add_index("classstatus", XMLDB_INDEX_NOTUNIQUE, ["classid", "status"]);
        $table->add_index("companyuser", XMLDB_INDEX_NOTUNIQUE, ["companyid", "userid"]);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026121107, "koperedashboard", "corporate");
    }
    if ($oldversion < 2026121108) {
        upgrade_plugin_savepoint(true, 2026121108, "koperedashboard", "corporate");
    }
    if ($oldversion < 2026121109) {
        upgrade_plugin_savepoint(true, 2026121109, "koperedashboard", "corporate");
    }
    if ($oldversion < 2026121110) {
        upgrade_plugin_savepoint(true, 2026121110, "koperedashboard", "corporate");
    }
    if ($oldversion < 2026121111) {
        $table = new xmldb_table("koperedashboard_corp_notify");
        $table->add_field("id", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field("companyid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("rulekey", XMLDB_TYPE_CHAR, "32", null, XMLDB_NOTNULL, null, null);
        $table->add_field("ownerid", XMLDB_TYPE_INTEGER, "10", null, null, null, null);
        $table->add_field("enabled", XMLDB_TYPE_INTEGER, "1", null, XMLDB_NOTNULL, null, "0");
        $table->add_field("audience", XMLDB_TYPE_CHAR, "12", null, XMLDB_NOTNULL, null, "manager");
        $table->add_field("threshold", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, "30");
        $table->add_field("intervaldays", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, "7");
        $table->add_field("cursorid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, "0");
        $table->add_field("lastscan", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, "0");
        $table->add_field("timecreated", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("timemodified", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_key("primary", XMLDB_KEY_PRIMARY, ["id"]);
        $table->add_key("companyfk", XMLDB_KEY_FOREIGN, ["companyid"], "koperedashboard_corp_company", ["id"]);
        $table->add_key("ownerfk", XMLDB_KEY_FOREIGN, ["ownerid"], "user", ["id"]);
        $table->add_index("companyrule", XMLDB_INDEX_UNIQUE, ["companyid", "rulekey"]);
        $table->add_index("dueidx", XMLDB_INDEX_NOTUNIQUE, ["enabled", "lastscan"]);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table("koperedashboard_corp_notice");
        $table->add_field("id", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field("companyid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("notifyid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("userid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("dedupkey", XMLDB_TYPE_CHAR, "64", null, XMLDB_NOTNULL, null, null);
        $table->add_field("status", XMLDB_TYPE_INTEGER, "1", null, XMLDB_NOTNULL, null, "0");
        $table->add_field("timecreated", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("timemodified", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_key("primary", XMLDB_KEY_PRIMARY, ["id"]);
        $table->add_key("companyfk", XMLDB_KEY_FOREIGN, ["companyid"], "koperedashboard_corp_company", ["id"]);
        $table->add_key("notifyfk", XMLDB_KEY_FOREIGN, ["notifyid"], "koperedashboard_corp_notify", ["id"]);
        $table->add_key("userfk", XMLDB_KEY_FOREIGN, ["userid"], "user", ["id"]);
        $table->add_index("dedupuniq", XMLDB_INDEX_UNIQUE, ["dedupkey"]);
        $table->add_index("usertime", XMLDB_INDEX_NOTUNIQUE, ["userid", "timecreated"]);
        $table->add_index("retention", XMLDB_INDEX_NOTUNIQUE, ["timecreated"]);
        $table->add_index("stateage", XMLDB_INDEX_NOTUNIQUE, ["status", "timemodified"]);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026121111, "koperedashboard", "corporate");
    }
    if ($oldversion < 2026121112) {
        $table = new xmldb_table("koperedashboard_corp_offer");
        $table->add_field("id", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field("companyid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("catalogid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("currency", XMLDB_TYPE_CHAR, "3", null, XMLDB_NOTNULL, null, "BRL");
        $table->add_field("unitminor", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("minquantity", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("maxquantity", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("validdays", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("reusable", XMLDB_TYPE_INTEGER, "1", null, XMLDB_NOTNULL, null, "1");
        $table->add_field("status", XMLDB_TYPE_INTEGER, "1", null, XMLDB_NOTNULL, null, "0");
        $table->add_field("revision", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, "1");
        $table->add_field("timecreated", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("timemodified", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_key("primary", XMLDB_KEY_PRIMARY, ["id"]);
        $table->add_key("companyfk", XMLDB_KEY_FOREIGN, ["companyid"], "koperedashboard_corp_company", ["id"]);
        $table->add_key("catalogfk", XMLDB_KEY_FOREIGN, ["catalogid"], "koperedashboard_corp_course", ["id"]);
        $table->add_index("cataloguniq", XMLDB_INDEX_UNIQUE, ["catalogid"]);
        $table->add_index("companystatus", XMLDB_INDEX_NOTUNIQUE, ["companyid", "status"]);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table("koperedashboard_corp_order");
        $table->add_field("id", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field("companyid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("catalogid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("offerid", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("userid", XMLDB_TYPE_INTEGER, "10", null, null, null, null);
        $table->add_field("requestkey", XMLDB_TYPE_CHAR, "64", null, XMLDB_NOTNULL, null, null);
        $table->add_field("offerrevision", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("currency", XMLDB_TYPE_CHAR, "3", null, XMLDB_NOTNULL, null, null);
        $table->add_field("unitminor", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("quantity", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("totalminor", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("validdays", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("reusable", XMLDB_TYPE_INTEGER, "1", null, XMLDB_NOTNULL, null, null);
        $table->add_field("status", XMLDB_TYPE_INTEGER, "1", null, XMLDB_NOTNULL, null, "0");
        $table->add_field("timecreated", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_field("timemodified", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, null);
        $table->add_key("primary", XMLDB_KEY_PRIMARY, ["id"]);
        $table->add_key("companyfk", XMLDB_KEY_FOREIGN, ["companyid"], "koperedashboard_corp_company", ["id"]);
        $table->add_key("catalogfk", XMLDB_KEY_FOREIGN, ["catalogid"], "koperedashboard_corp_course", ["id"]);
        $table->add_key("offerfk", XMLDB_KEY_FOREIGN, ["offerid"], "koperedashboard_corp_offer", ["id"]);
        $table->add_key("userfk", XMLDB_KEY_FOREIGN, ["userid"], "user", ["id"]);
        $table->add_index("requestuniq", XMLDB_INDEX_UNIQUE, ["requestkey"]);
        $table->add_index("companystatus", XMLDB_INDEX_NOTUNIQUE, ["companyid", "status"]);
        $table->add_index("companyuser", XMLDB_INDEX_NOTUNIQUE, ["companyid", "userid"]);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026121112, "koperedashboard", "corporate");
    }
    if ($oldversion < 2026121213) {
        $table = new xmldb_table("koperedashboard_corp_order");
        $field = new xmldb_field("licenseid", XMLDB_TYPE_INTEGER, "10", null, null, null, null, "timemodified");
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field("lastcheck", XMLDB_TYPE_INTEGER, "10", null, XMLDB_NOTNULL, null, "0", "licenseid");
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // The unique index also provides the physical lookup for the XMLDB foreign key.
        $index = new xmldb_index("licenseuniq", XMLDB_INDEX_UNIQUE, ["licenseid"]);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        $index = new xmldb_index("reconcileidx", XMLDB_INDEX_NOTUNIQUE, ["status", "lastcheck"]);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_plugin_savepoint(true, 2026121213, "koperedashboard", "corporate");
    }
    if ($oldversion < 2026121214) {
        upgrade_plugin_savepoint(true, 2026121214, "koperedashboard", "corporate");
    }
    return true;
}
