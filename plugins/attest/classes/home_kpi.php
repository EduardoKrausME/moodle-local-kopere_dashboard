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
 * home_kpi.php.
 *
 * @package    koperedashboard_attest
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_attest;

use context;
use moodle_url;
use xmldb_table;

/**
 * Class home_kpi
 */
class home_kpi {
    /** @var int Fixed dashboard priority. Lower numbers are displayed first. */
    public static $priority = 991;

    /**
     * Return the KPI data for the Kopere Dashboard home.
     *
     * @param context $context
     * @return array|null
     */
    public static function get_metric(context $context): ?array {
        global $DB;

        if (!has_capability("koperedashboard/attest:manage", $context)) {
            return null;
        }

        if (!self::table_exists("koperedashboard_attest_issue")) {
            return null;
        }

        $value = $DB->count_records_select(
            "koperedashboard_attest_issue",
            "tplid > 0 AND validuntil >= :now",
            ["now" => time()]
        );

        return [
            "title" => get_string("home_kpi_title", "koperedashboard_attest"),
            "value" => self::format_number((int) $value),
            "subtitle" => get_string("home_kpi_subtitle", "koperedashboard_attest"),
            "url" => (new moodle_url("/local/kopere_dashboard/plugins/attest/manage.php"))->out(false),
            "style" => "kopere_dashboard-kpi-cyan",
        ];
    }

    /**
     * Check if a database table exists.
     *
     * @param string $tablename
     * @return bool
     */
    private static function table_exists(string $tablename): bool {
        global $DB;

        return $DB->get_manager()->table_exists(new xmldb_table($tablename));
    }

    /**
     * Format a KPI number.
     *
     * @param int $value
     * @return string
     */
    private static function format_number(int $value): string {
        return number_format($value, 0, ",", ".");
    }
}
