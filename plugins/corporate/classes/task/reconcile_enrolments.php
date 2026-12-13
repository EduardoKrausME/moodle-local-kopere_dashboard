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
 * Bounded corporate enrolment lifecycle reconciliation.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\task;

use koperedashboard_corporate\service\enrolment_writer;

/**
 * Inspect corporate bindings in bounded pages without impersonating a user.
 */
final class reconcile_enrolments extends \core\task\scheduled_task {
    /**
     * Localized task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string("taskreconcileenrolments", "koperedashboard_corporate");
    }

    /**
     * Advance a keyset cursor only after processing a complete page.
     */
    public function execute() {
        $cursor = (int)get_config("koperedashboard_corporate", "enrolmentreconcilecursor");
        $result = $this->process_page($cursor);
        set_config("enrolmentreconcilecursor", $result["cursor"], "koperedashboard_corporate");
        mtrace("Corporate enrolment reconciliation: " . json_encode($result["counts"], JSON_THROW_ON_ERROR));
    }

    /**
     * Reconcile a bounded page. A zero cursor starts a fresh sweep.
     *
     * @param int $cursor Last processed binding ID.
     * @param int $limit Page size, capped at 100.
     * @return array Next cursor and aggregate outcomes.
     */
    public function process_page(int $cursor, int $limit = 100): array {
        global $DB;
        $limit = max(1, min(100, $limit));
        $records = $DB->get_records_select("koperedashboard_corp_enrol", "id > :cursor",
            ["cursor" => max(0, $cursor)], "id ASC", "id", 0, $limit);
        $counts = [];
        $next = 0;
        foreach ($records as $record) {
            $state = (new enrolment_writer())->reconcile((int)$record->id);
            $counts[$state] = ($counts[$state] ?? 0) + 1;
            $next = (int)$record->id;
        }
        return ["cursor" => count($records) === $limit ? $next : 0, "counts" => $counts];
    }
}
