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
 * Corporate class validation.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\service;

use moodle_exception;
use stdClass;

/**
 * Normalize class metadata without accepting arbitrary properties.
 */
final class class_terms {
    /**
     * Validate class fields and normalize the internal identifier.
     *
     * @param stdClass $data Submitted fields.
     * @return array
     */
    public static function normalize(stdClass $data): array {
        $name = trim(clean_param((string)($data->name ?? ""), PARAM_TEXT));
        $code = strtoupper(trim((string)($data->idnumber ?? "")));
        $description = trim(clean_param((string)($data->description ?? ""), PARAM_TEXT));
        if ($name === "" || \core_text::strlen($name) > 160 || !preg_match("/^[A-Z0-9][A-Z0-9._-]{0,39}$/D", $code)
                || \core_text::strlen($description) > 4000) {
            throw new moodle_exception("invalidclassterms", "koperedashboard_corporate");
        }
        $terms = ["name" => $name, "idnumber" => $code, "description" => $description];
        foreach (["capacity", "timestart", "timeend", "status"] as $key) {
            $value = $data->$key ?? null;
            if (!is_int($value) && (!is_string($value) || !ctype_digit($value))) {
                throw new moodle_exception("invalidclassterms", "koperedashboard_corporate");
            }
            $terms[$key] = (int)$value;
        }
        if ($terms["capacity"] < 0 || $terms["capacity"] > 1000000
                || $terms["timestart"] < 0 || $terms["timeend"] < 0
                || ($terms["timeend"] && $terms["timeend"] <= $terms["timestart"])
                || !in_array($terms["status"], [0, 1], true)) {
            throw new moodle_exception("invalidclassterms", "koperedashboard_corporate");
        }
        return $terms;
    }
}
