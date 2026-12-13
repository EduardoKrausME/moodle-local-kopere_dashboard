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
 * Corporate management capabilities.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

$capabilities = [
    "koperedashboard/corporate:view" => [
        "captype" => "read",
        "contextlevel" => CONTEXT_SYSTEM,
        "archetypes" => [],
        "riskbitmask" => RISK_PERSONAL,
    ],
    "koperedashboard/corporate:manageall" => [
        "captype" => "write",
        "contextlevel" => CONTEXT_SYSTEM,
        "archetypes" => [],
        "riskbitmask" => RISK_PERSONAL | RISK_DATALOSS,
    ],
    "koperedashboard/corporate:managecompanies" => [
        "captype" => "write",
        "contextlevel" => CONTEXT_SYSTEM,
        "archetypes" => [],
        "riskbitmask" => RISK_PERSONAL | RISK_DATALOSS,
    ],
    "koperedashboard/corporate:managemanagers" => [
        "captype" => "write",
        "contextlevel" => CONTEXT_SYSTEM,
        "archetypes" => [],
        "riskbitmask" => RISK_PERSONAL | RISK_DATALOSS,
    ],
    "koperedashboard/corporate:manageusers" => [
        "captype" => "write",
        "contextlevel" => CONTEXT_SYSTEM,
        "archetypes" => [],
        "riskbitmask" => RISK_PERSONAL | RISK_DATALOSS,
    ],
    "koperedashboard/corporate:managecatalog" => [
        "captype" => "write",
        "contextlevel" => CONTEXT_SYSTEM,
        "archetypes" => [],
        "riskbitmask" => RISK_DATALOSS,
    ],
    "koperedashboard/corporate:managelicenses" => [
        "captype" => "write",
        "contextlevel" => CONTEXT_SYSTEM,
        "archetypes" => [],
        "riskbitmask" => RISK_DATALOSS,
    ],
    "koperedashboard/corporate:manageclasses" => [
        "captype" => "write",
        "contextlevel" => CONTEXT_SYSTEM,
        "archetypes" => [],
        "riskbitmask" => RISK_DATALOSS,
    ],
    "koperedashboard/corporate:manageenrolments" => [
        "captype" => "write",
        "contextlevel" => CONTEXT_SYSTEM,
        "archetypes" => [],
        "riskbitmask" => RISK_PERSONAL | RISK_DATALOSS,
    ],
    "koperedashboard/corporate:viewprogress" => [
        "captype" => "read",
        "contextlevel" => CONTEXT_SYSTEM,
        "archetypes" => [],
        "riskbitmask" => RISK_PERSONAL,
    ],
    "koperedashboard/corporate:viewgrades" => [
        "captype" => "read",
        "contextlevel" => CONTEXT_SYSTEM,
        "archetypes" => [],
        "riskbitmask" => RISK_PERSONAL,
    ],
    "koperedashboard/corporate:viewcertificates" => [
        "captype" => "read",
        "contextlevel" => CONTEXT_SYSTEM,
        "archetypes" => [],
        "riskbitmask" => RISK_PERSONAL,
    ],
    "koperedashboard/corporate:exportreports" => [
        "captype" => "read",
        "contextlevel" => CONTEXT_SYSTEM,
        "archetypes" => [],
        "riskbitmask" => RISK_PERSONAL,
    ],
    "koperedashboard/corporate:managenotifications" => [
        "captype" => "write",
        "contextlevel" => CONTEXT_SYSTEM,
        "archetypes" => [],
        "riskbitmask" => RISK_PERSONAL,
    ],
    "koperedashboard/corporate:manageoffers" => [
        "captype" => "write",
        "contextlevel" => CONTEXT_SYSTEM,
        "archetypes" => [],
        "riskbitmask" => RISK_PERSONAL,
    ],
    "koperedashboard/corporate:purchaselicenses" => [
        "captype" => "write",
        "contextlevel" => CONTEXT_SYSTEM,
        "archetypes" => [],
        "riskbitmask" => RISK_PERSONAL,
    ],
    "koperedashboard/corporate:vieworders" => [
        "captype" => "read",
        "contextlevel" => CONTEXT_SYSTEM,
        "archetypes" => [],
        "riskbitmask" => RISK_PERSONAL,
    ],
];
