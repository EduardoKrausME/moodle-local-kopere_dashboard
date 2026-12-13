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
 * Bounded report authorization and selection.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use koperedashboard_corporate\report\columns;
use koperedashboard_corporate\report\registry;
use moodle_exception;

/**
 * Centralize filter and column allowlists for screen and export.
 */
final class report_service {
    /** Maximum report rows per request. */
    public const MAX_ROWS = 500;

    /** Maximum UTF-8 bytes of selected values. */
    public const MAX_CELL_BYTES = 2097152;

    /**
     * Validate filters and reject unsupported combinations, rather than silently broadening them.
     *
     * @param string $type Report type.
     * @param array $filter Input filters.
     * @return array
     */
    public function filters(string $type, array $filter): array {
        $filter += ["catalogid" => 0, "classid" => 0, "query" => "", "from" => 0, "until" => 0, "status" => -1];
        if ($filter["companyid"] <= 0 || $filter["catalogid"] < 0 || $filter["classid"] < 0
                || $filter["from"] < 0 || $filter["until"] < 0 || ($filter["until"] && $filter["until"] <= $filter["from"])
                || !in_array($filter["status"], [-1, 0, 1], true)
                || \core_text::strlen($filter["query"]) > 100
                || ($filter["classid"] && (!$filter["catalogid"]
                    || !in_array($type, ["classes", "enrolments", "progress", "grades", "certificates"], true)))
                || ($filter["catalogid"] && $type === "members")
                || ($filter["status"] !== -1 && in_array($type, ["progress", "grades", "certificates", "movements"], true))
                || (($filter["from"] || $filter["until"]) && in_array($type, ["progress", "grades", "licences"], true))) {
            throw new moodle_exception("invalidfield", "koperedashboard_corporate");
        }
        return $filter;
    }

    /**
     * Reject unknown or duplicated columns and preserve requested order.
     *
     * @param array $allowed Column label map.
     * @param array $requested Requested keys.
     * @return array
     */
    public function selection(array $allowed, array $requested): array {
        if (!$requested) {
            return $allowed;
        }
        if (count($requested) !== count(array_unique($requested)) || array_diff($requested, array_keys($allowed))) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
        $result = [];
        foreach ($requested as $key) {
            $result[$key] = $allowed[$key];
        }
        return $result;
    }

    /**
     * Collect a strictly bounded snapshot for display or atomic file generation.
     *
     * @param string $type Source.
     * @param array $filter Filters.
     * @param array $requested Selected columns.
     * @param bool $export Require export capability.
     * @return array
     */
    public function snapshot(string $type, array $filter, array $requested, bool $export = false): array {
        $filter = $this->filters($type, $filter);
        $source = (new registry())->get($filter["companyid"], $type, $export);
        $labels = $this->selection($source->columns(), $requested);
        $rows = [];
        $documents = [];
        $bytes = 0;
        foreach ($source->rows($filter) as $row) {
            if (count($rows) >= self::MAX_ROWS) {
                throw new moodle_exception("report_limit", "koperedashboard_corporate");
            }
            $values = [];
            foreach ($labels as $key => $label) {
                $values[$key] = columns::cell($row[$key] ?? null);
                $bytes += strlen($values[$key]);
                if ($bytes > self::MAX_CELL_BYTES) {
                    throw new moodle_exception("report_limit", "koperedashboard_corporate");
                }
            }
            $rows[] = $values;
            if ($type === "certificates" && $row["hasfile"]) {
                $documents[] = [(int)$row["catalogid"], (int)$row["issueid"]];
            }
        }
        (new registry())->require_source($filter["companyid"], $type, $export);
        return ["columns" => $labels, "rows" => $rows, "documents" => $documents, "total" => count($rows)];
    }
}
