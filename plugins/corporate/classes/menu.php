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
 * Corporate management menu.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use context;
use koperedashboard_corporate\access\company_access;
use local_kopere_dashboard\api\subplugin_manager;

/**
 * Dashboard menu integration.
 */
final class menu {
    /**
     * Return the menu definition only for an authorized dashboard actor.
     *
     * @param context $context Page context.
     * @return array
     */
    public static function get_definition(context $context): array {
        if (!(new company_access())->can_view()) {
            return [];
        }
        return [
            "category" => subplugin_manager::CAT_ACADEMIC,
            "items" => [
                [
                    "title" => get_string("menu_title", "koperedashboard_corporate"),
                    "description" => get_string("menu_desc", "koperedashboard_corporate"),
                    "url" => "/local/kopere_dashboard/plugins/corporate/",
                    "icon" => "business",
                    "capability" => company_access::VIEW,
                    "children" => [[
                        "title" => get_string("companies", "koperedashboard_corporate"),
                        "url" => "/local/kopere_dashboard/plugins/corporate/companies.php",
                        "icon" => "business",
                        "capability" => company_access::VIEW,
                    ]],
                ],
            ],
        ];
    }
}
