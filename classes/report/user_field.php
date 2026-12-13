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
 * Introduced  29/12/2022 11:24.
 *
 * @package    local_kopere_dashboard
 * @copyright  2017 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_kopere_dashboard\report;

/**
 * Class user_field
 *
 * @package local_kopere_dashboard\report
 */
class user_field {
    /**
     * Function get_all_user_name_fields
     *
     * @param bool $returnsql
     * @param null $tableprefix
     *
     * @return array|string
     */
    public static function get_all_user_name_fields($returnsql = false, $tableprefix = null) {
        $alternatenames = [
            // Para a função fullname().
            "firstnamephonetic" => "firstnamephonetic",
            "lastnamephonetic" => "lastnamephonetic",
            "middlename" => "middlename",
            "alternatename" => "alternatename",
            "firstname" => "firstname",
            "lastname" => "lastname",

            // Para as configurações do setting.
            "institution" => "institution",
            "department" => "department",
            "phone1" => "phone1",
            "phone2" => "phone2",
            "address" => "address",
            "description" => "description",
            "city" => "city",
            "country" => "country",
            "timezone" => "timezone",
            "firstaccess" => "firstaccess",
            "lastaccess" => "lastaccess",
            "lastlogin" => "lastlogin",
            "lastip" => "lastip",
        ];

        // Create an sql field snippet if requested.
        if ($returnsql) {
            if ($tableprefix) {
                foreach ($alternatenames as $key => $altname) {
                    $alternatenames[$key] = "{$tableprefix}.{$altname}";
                }
            }
            $alternatenames = implode(",", $alternatenames);
        }
        return $alternatenames;
    }
}
