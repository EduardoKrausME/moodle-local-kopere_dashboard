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
 * Upgrade steps for the Contracts subplugin.
 *
 * @package   koperedashboard_contracts
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Upgrade the Contracts subplugin.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_koperedashboard_contracts_upgrade(int $oldversion): bool {
    global $DB;

    if ($oldversion < 2026120700) {
        $dbman = $DB->get_manager();
        $tables = [
            "koperedashboard_contract_courses" => "koperedashboard_contract_crs",
            "koperedashboard_contract_accept" => "koperedashboard_contract_acc",
        ];

        foreach ($tables as $oldname => $newname) {
            $oldtable = new xmldb_table($oldname);
            $newtable = new xmldb_table($newname);

            if ($dbman->table_exists($oldtable)) {
                if ($dbman->table_exists($newtable)) {
                    throw new coding_exception("Cannot rename {$oldname}: {$newname} already exists.");
                }
                $dbman->rename_table($oldtable, $newname);
            }
        }

        upgrade_plugin_savepoint(true, 2026120700, "koperedashboard", "contracts");
    }

    return true;
}
