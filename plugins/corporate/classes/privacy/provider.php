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
 * Privacy provider for corporate memberships and grants.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\privacy;

use context_system;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Corporate relationship records are stored in the system context.
 */
final class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\core_userlist_provider {

    /**
     * Describe personal information stored in corporate relationships and delegation.
     *
     * @param collection $collection Metadata collection.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table("koperedashboard_corp_member", [
            "companyid" => "privacy:metadata:companyid",
            "userid" => "privacy:metadata:userid",
            "status" => "privacy:metadata:status",
            "timecreated" => "privacy:metadata:timecreated",
            "timemodified" => "privacy:metadata:timemodified",
            "timeended" => "privacy:metadata:timeended",
        ], "privacy:metadata:member");
        $collection->add_database_table("koperedashboard_corp_grant", [
            "companyid" => "privacy:metadata:companyid",
            "userid" => "privacy:metadata:userid",
            "permission" => "privacy:metadata:permission",
            "status" => "privacy:metadata:status",
            "timecreated" => "privacy:metadata:timecreated",
            "timemodified" => "privacy:metadata:timemodified",
        ], "privacy:metadata:grant");
        $collection->add_database_table("koperedashboard_corp_company", [
            "contactuserid" => "privacy:metadata:contactuserid",
            "taxid" => "privacy:metadata:contactdata",
            "email" => "privacy:metadata:contactdata",
            "phone" => "privacy:metadata:contactdata",
            "address" => "privacy:metadata:contactdata",
            "city" => "privacy:metadata:contactdata",
            "postcode" => "privacy:metadata:contactdata",
        ], "privacy:metadata:company");
        $collection->add_database_table("koperedashboard_corp_invite", [
            "companyid" => "privacy:metadata:companyid",
            "userid" => "privacy:metadata:userid",
            "tokenhash" => "privacy:metadata:tokenhash",
            "status" => "privacy:metadata:status",
            "timecreated" => "privacy:metadata:timecreated",
            "timeexpires" => "privacy:metadata:timeexpires",
            "timemodified" => "privacy:metadata:timemodified",
        ], "privacy:metadata:invite");
        $collection->add_database_table("koperedashboard_corp_enrol", [
            "companyid" => "privacy:metadata:companyid",
            "userid" => "privacy:metadata:userid",
            "catalogid" => "privacy:metadata:catalogid",
            "classid" => "privacy:metadata:classid",
            "allocid" => "privacy:metadata:allocid",
            "ueid" => "privacy:metadata:ueid",
            "status" => "privacy:metadata:status",
            "timecreated" => "privacy:metadata:timecreated",
            "timemodified" => "privacy:metadata:timemodified",
        ], "privacy:metadata:enrol");
        $collection->add_database_table("koperedashboard_corp_alloc", [
            "userid" => "privacy:metadata:userid",
            "licenseid" => "privacy:metadata:licenseid",
            "units" => "privacy:metadata:units",
            "status" => "privacy:metadata:status",
            "timecreated" => "privacy:metadata:timecreated",
            "timemodified" => "privacy:metadata:timemodified",
        ], "privacy:metadata:alloc");
        $collection->add_database_table("koperedashboard_corp_notify", [
            "companyid" => "privacy:metadata:companyid",
            "ownerid" => "privacy:metadata:noticeowner",
            "rulekey" => "privacy:metadata:noticerule",
            "enabled" => "privacy:metadata:status",
            "audience" => "privacy:metadata:noticeaudience",
            "threshold" => "privacy:metadata:noticethreshold",
            "intervaldays" => "privacy:metadata:noticeinterval",
            "timecreated" => "privacy:metadata:timecreated",
            "timemodified" => "privacy:metadata:timemodified",
        ], "privacy:metadata:notify");
        $collection->add_database_table("koperedashboard_corp_notice", [
            "companyid" => "privacy:metadata:companyid",
            "notifyid" => "privacy:metadata:noticerule",
            "userid" => "privacy:metadata:userid",
            "dedupkey" => "privacy:metadata:noticededup",
            "status" => "privacy:metadata:status",
            "timecreated" => "privacy:metadata:timecreated",
            "timemodified" => "privacy:metadata:timemodified",
        ], "privacy:metadata:notice");
        $collection->add_database_table("koperedashboard_corp_order", [
            "companyid" => "privacy:metadata:companyid",
            "catalogid" => "privacy:metadata:catalogid",
            "offerid" => "privacy:metadata:commercialterms",
            "licenseid" => "privacy:metadata:commercialterms",
            "lastcheck" => "privacy:metadata:timemodified",
            "userid" => "privacy:metadata:userid",
            "requestkey" => "privacy:metadata:commercialkey",
            "offerrevision" => "privacy:metadata:commercialterms",
            "currency" => "privacy:metadata:commercialterms",
            "unitminor" => "privacy:metadata:commercialterms",
            "quantity" => "privacy:metadata:commercialterms",
            "totalminor" => "privacy:metadata:commercialterms",
            "validdays" => "privacy:metadata:commercialterms",
            "reusable" => "privacy:metadata:commercialterms",
            "status" => "privacy:metadata:status",
            "timecreated" => "privacy:metadata:timecreated",
            "timemodified" => "privacy:metadata:timemodified",
        ], "privacy:metadata:commercialorder");
        $collection->add_subsystem_link("core_message", [], "privacy:metadata:coremessage");
        $collection->add_subsystem_link("core_customfield", [], "privacy:metadata:customfield");
        return $collection;
    }

    /**
     * Find the system context if the user has corporate relationship data.
     *
     * @param int $userid User identifier.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $list = new contextlist();
        if ($DB->record_exists("koperedashboard_corp_member", ["userid" => $userid])
                || $DB->record_exists("koperedashboard_corp_grant", ["userid" => $userid])
                || $DB->record_exists("koperedashboard_corp_company", ["contactuserid" => $userid])
                || $DB->record_exists("koperedashboard_corp_invite", ["userid" => $userid])
                || $DB->record_exists("koperedashboard_corp_enrol", ["userid" => $userid])
                || $DB->record_exists("koperedashboard_corp_alloc", ["userid" => $userid])
                || $DB->record_exists("koperedashboard_corp_notify", ["ownerid" => $userid])
                || $DB->record_exists("koperedashboard_corp_notice", ["userid" => $userid])
                || $DB->record_exists("koperedashboard_corp_order", ["userid" => $userid])) {
            $list->add_system_context();
        }
        return $list;
    }

    /**
     * List users with corporate relationship data in the system context.
     *
     * @param userlist $userlist User list.
     */
    public static function get_users_in_context(userlist $userlist): void {
        if ($userlist->get_context()->id !== context_system::instance()->id) {
            return;
        }
        $userlist->add_from_sql("userid", "SELECT DISTINCT userid FROM {koperedashboard_corp_member}", []);
        $userlist->add_from_sql("userid", "SELECT DISTINCT userid FROM {koperedashboard_corp_grant}", []);
        $userlist->add_from_sql("userid", "SELECT DISTINCT userid FROM {koperedashboard_corp_invite}", []);
        $userlist->add_from_sql("userid", "SELECT DISTINCT userid FROM {koperedashboard_corp_enrol}", []);
        $userlist->add_from_sql("userid", "SELECT DISTINCT userid FROM {koperedashboard_corp_alloc} WHERE userid IS NOT NULL", []);
        $userlist->add_from_sql("userid", "SELECT DISTINCT userid FROM {koperedashboard_corp_notice}", []);
        $userlist->add_from_sql("userid", "SELECT DISTINCT userid FROM {koperedashboard_corp_order} WHERE userid IS NOT NULL", []);
        $userlist->add_from_sql("ownerid",
            "SELECT DISTINCT ownerid FROM {koperedashboard_corp_notify} WHERE ownerid IS NOT NULL", []);
        $userlist->add_from_sql("contactuserid",
            "SELECT DISTINCT contactuserid FROM {koperedashboard_corp_company} WHERE contactuserid IS NOT NULL", []);
    }

    /**
     * Export only the approved user's corporate links.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $context = context_system::instance();
        if (!in_array($context->id, $contextlist->get_contextids())) {
            return;
        }
        $userid = $contextlist->get_user()->id;
        $members = $DB->get_records("koperedashboard_corp_member", ["userid" => $userid], "id ASC",
            "id, companyid, status, timecreated, timemodified, timeended");
        $grants = $DB->get_records("koperedashboard_corp_grant", ["userid" => $userid], "id ASC",
            "id, companyid, permission, status, timecreated, timemodified");
        writer::with_context($context)->export_data(
            [get_string("pluginname", "koperedashboard_corporate")],
            (object)["memberships" => array_values($members), "grants" => array_values($grants),
                "invitations" => array_values($DB->get_records("koperedashboard_corp_invite", ["userid" => $userid],
                    "id ASC", "id, companyid, status, timecreated, timeexpires, timemodified")),
                "enrolments" => array_values($DB->get_records("koperedashboard_corp_enrol", ["userid" => $userid],
                    "id ASC", "id, companyid, catalogid, classid, allocid, ueid, status, timecreated, timemodified")),
                "allocations" => array_values($DB->get_records("koperedashboard_corp_alloc", ["userid" => $userid],
                    "id ASC", "id, licenseid, units, status, timecreated, timemodified")),
                "notificationrules" => array_values($DB->get_records("koperedashboard_corp_notify", ["ownerid" => $userid],
                    "id ASC", "id, companyid, rulekey, enabled, audience, threshold, intervaldays, timecreated, timemodified")),
                "notificationhistory" => array_values($DB->get_records("koperedashboard_corp_notice", ["userid" => $userid],
                    "id ASC", "id, companyid, notifyid, status, timecreated, timemodified")),
                "commercialrequests" => array_values($DB->get_records("koperedashboard_corp_order", ["userid" => $userid],
                    "id ASC", "id, companyid, catalogid, offerid, offerrevision, currency, unitminor, quantity,
                    totalminor, validdays, reusable, status, timecreated, timemodified")),
                "contacts" => array_values($DB->get_records("koperedashboard_corp_company", ["contactuserid" => $userid],
                    "id ASC", "id, taxid, email, phone, address, city, postcode"))]
        );
    }

    /**
     * Delete corporate relationship data for an approved user.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        if (in_array(context_system::instance()->id, $contextlist->get_contextids())) {
            self::delete_users([(int)$contextlist->get_user()->id]);
        }
    }

    /**
     * Delete corporate relationship data in the approved system context.
     *
     * @param \context $context Approved context.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->id !== context_system::instance()->id) {
            return;
        }
        (new \koperedashboard_corporate\service\member_service())->locked(static function() use ($DB) {
            enrolment_erasure::erase(null);
            membership_erasure::erase(null);
            $DB->delete_records("koperedashboard_corp_notice");
            $DB->delete_records_select("koperedashboard_corp_order", "status IN (0, 1) AND licenseid IS NULL AND lastcheck = 0");
            $DB->set_field_select("koperedashboard_corp_order", "userid", null, "userid IS NOT NULL");
            $DB->delete_records("koperedashboard_corp_notify");
            $DB->delete_records("koperedashboard_corp_invite");
            $DB->delete_records("koperedashboard_corp_grant");
            $DB->delete_records("koperedashboard_corp_member");
            self::clear_contacts("contactuserid IS NOT NULL", []);
        });
    }

    /**
     * Delete corporate relationships of approved users only.
     *
     * @param approved_userlist $userlist Approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        if ($userlist->get_context()->id === context_system::instance()->id) {
            self::delete_users($userlist->get_userids());
        }
    }

    /**
     * Remove selected corporate relationships without touching core accounts.
     *
     * @param int[] $userids Approved user identifiers.
     */
    private static function delete_users(array $userids): void {
        global $DB;
        if (!$userids) {
            return;
        }
        (new \koperedashboard_corporate\service\member_service())->locked(static function() use ($DB, $userids) {
            enrolment_erasure::erase($userids);
            membership_erasure::erase($userids);
            $DB->delete_records_list("koperedashboard_corp_notice", "userid", $userids);
            [$buyersql, $buyerparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, "buyer");
            $DB->delete_records_select("koperedashboard_corp_order",
                "userid " . $buyersql . " AND status IN (0, 1) AND licenseid IS NULL AND lastcheck = 0", $buyerparams);
            $DB->set_field_select("koperedashboard_corp_order", "userid", null, "userid " . $buyersql, $buyerparams);
            [$ownersql, $ownerparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, "owner");
            $DB->set_field_select("koperedashboard_corp_notify", "enabled", 0, "ownerid " . $ownersql, $ownerparams);
            $DB->set_field_select("koperedashboard_corp_notify", "cursorid", 0, "ownerid " . $ownersql, $ownerparams);
            $DB->set_field_select("koperedashboard_corp_notify", "ownerid", null, "ownerid " . $ownersql, $ownerparams);
            $DB->delete_records_list("koperedashboard_corp_invite", "userid", $userids);
            $DB->delete_records_list("koperedashboard_corp_grant", "userid", $userids);
            $DB->delete_records_list("koperedashboard_corp_member", "userid", $userids);
            [$sql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            self::clear_contacts("contactuserid " . $sql, $params);
        });
    }

    /**
     * Remove personal contact details while preserving the legal entity and relationships.
     *
     * @param string $where Internal SQL condition.
     * @param array $params SQL parameters.
     */
    private static function clear_contacts(string $where, array $params): void {
        global $DB;
        foreach (["taxid", "email", "phone", "address", "city", "postcode"] as $field) {
            $DB->set_field_select("koperedashboard_corp_company", $field, null, $where, $params);
        }
        $DB->set_field_select("koperedashboard_corp_company", "contactuserid", null, $where, $params);
    }
}
