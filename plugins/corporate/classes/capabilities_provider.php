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
 * Corporate capabilities for the dashboard permission manager.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use koperedashboard_corporate\access\company_access;

/**
 * Permission management integration.
 */
final class capabilities_provider {
    /**
     * Return the supported Moodle capabilities.
     *
     * @return array
     */
    public static function get_capabilities(): array {
        return [
            company_access::VIEW => [
                "name" => get_string("cap_view", "koperedashboard_corporate"),
                "description" => get_string("cap_view_desc", "koperedashboard_corporate"),
            ],
            company_access::MANAGE_COMPANIES => [
                "name" => get_string("cap_managecompanies", "koperedashboard_corporate"),
                "description" => get_string("cap_managecompanies_desc", "koperedashboard_corporate"),
            ],
            company_access::MANAGE_MANAGERS => [
                "name" => get_string("cap_managemanagers", "koperedashboard_corporate"),
                "description" => get_string("cap_managemanagers_desc", "koperedashboard_corporate"),
            ],
            company_access::MANAGE_USERS => [
                "name" => get_string("cap_manageusers", "koperedashboard_corporate"),
                "description" => get_string("cap_manageusers_desc", "koperedashboard_corporate"),
            ],
            company_access::MANAGE_CATALOG => [
                "name" => get_string("cap_managecatalog", "koperedashboard_corporate"),
                "description" => get_string("cap_managecatalog_desc", "koperedashboard_corporate"),
            ],
            company_access::MANAGE_LICENSES => [
                "name" => get_string("cap_managelicenses", "koperedashboard_corporate"),
                "description" => get_string("cap_managelicenses_desc", "koperedashboard_corporate"),
            ],
            company_access::MANAGE_CLASSES => [
                "name" => get_string("cap_manageclasses", "koperedashboard_corporate"),
                "description" => get_string("cap_manageclasses_desc", "koperedashboard_corporate"),
            ],
            company_access::MANAGE_ENROLMENTS => [
                "name" => get_string("cap_manageenrolments", "koperedashboard_corporate"),
                "description" => get_string("cap_manageenrolments_desc", "koperedashboard_corporate"),
            ],
            company_access::VIEW_PROGRESS => [
                "name" => get_string("cap_viewprogress", "koperedashboard_corporate"),
                "description" => get_string("cap_viewprogress_desc", "koperedashboard_corporate"),
            ],
            company_access::VIEW_GRADES => [
                "name" => get_string("cap_viewgrades", "koperedashboard_corporate"),
                "description" => get_string("cap_viewgrades_desc", "koperedashboard_corporate"),
            ],
            company_access::VIEW_CERTIFICATES => [
                "name" => get_string("cap_viewcertificates", "koperedashboard_corporate"),
                "description" => get_string("cap_viewcertificates_desc", "koperedashboard_corporate"),
            ],
            company_access::EXPORT_REPORTS => [
                "name" => get_string("cap_exportreports", "koperedashboard_corporate"),
                "description" => get_string("cap_exportreports_desc", "koperedashboard_corporate"),
            ],
            company_access::MANAGE_NOTIFICATIONS => [
                "name" => get_string("cap_managenotifications", "koperedashboard_corporate"),
                "description" => get_string("cap_managenotifications_desc", "koperedashboard_corporate"),
            ],
            company_access::MANAGE_OFFERS => [
                "name" => get_string("cap_manageoffers", "koperedashboard_corporate"),
                "description" => get_string("cap_manageoffers_desc", "koperedashboard_corporate"),
            ],
            company_access::PURCHASE_LICENSES => [
                "name" => get_string("cap_purchaselicenses", "koperedashboard_corporate"),
                "description" => get_string("cap_purchaselicenses_desc", "koperedashboard_corporate"),
            ],
            company_access::VIEW_ORDERS => [
                "name" => get_string("cap_vieworders", "koperedashboard_corporate"),
                "description" => get_string("cap_vieworders_desc", "koperedashboard_corporate"),
            ],
            company_access::MANAGE_ALL => [
                "name" => get_string("cap_manageall", "koperedashboard_corporate"),
                "description" => get_string("cap_manageall_desc", "koperedashboard_corporate"),
            ],
        ];
    }
}
