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
 * Moodle file serving callback.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

/**
 * Serve protected corporate files.
 *
 * @param stdClass $course Course.
 * @param stdClass $cm Course module.
 * @param context $context File context.
 * @param string $filearea File area.
 * @param array $args File arguments.
 * @param bool $forcedownload Download flag.
 * @param array $options Sending options.
 * @return bool
 */
function koperedashboard_corporate_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    return \koperedashboard_corporate\service\company_logo::serve($context, $filearea, $args, $forcedownload, $options);
}
