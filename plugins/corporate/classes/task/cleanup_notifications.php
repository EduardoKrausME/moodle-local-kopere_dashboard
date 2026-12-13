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
 * Scheduled notification history retention.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\task;

/**
 * Mark abandoned reservations and clean expired local history.
 */
final class cleanup_notifications extends \core\task\scheduled_task {
    /**
     * Localized task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string("taskcleanupnotifications", "koperedashboard_corporate");
    }

    /**
     * Perform bounded cleanup under the shared company lock.
     */
    public function execute() {
        $lock = \core\lock\lock_config::get_lock_factory("koperedashboard_corporate")->get_lock("companies", 0);
        if (!$lock) {
            return;
        }
        try {
            (new \koperedashboard_corporate\repository\notification_repository())->cleanup(time());
        } finally {
            $lock->release();
        }
    }
}
