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
 * Corporate custom field handler.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\customfield;

use context;
use context_system;
use core_customfield\field_controller;
use core_customfield\handler;
use koperedashboard_corporate\access\company_access;
use moodle_url;

/**
 * Native custom fields restricted to company metadata and non-file field types.
 */
final class company_handler extends handler {
    /**
     * Return the configuration context.
     *
     * @return context
     */
    public function get_configuration_context(): context {
        return context_system::instance();
    }

    /**
     * Return the configuration page URL.
     *
     * @return moodle_url
     */
    public function get_configuration_url(): moodle_url {
        return new moodle_url("/local/kopere_dashboard/plugins/corporate/customfields.php");
    }

    /**
     * Return the shared system context; authorization remains company-specific.
     *
     * @param int $instanceid Company identifier.
     * @return context
     */
    public function get_instance_context(int $instanceid = 0): context {
        return context_system::instance();
    }

    /**
     * Restrict schema configuration to global company administrators.
     *
     * @return bool
     */
    public function can_configure(): bool {
        return (new company_access())->can_create();
    }

    /**
     * Check company edit permission for a field.
     *
     * @param field_controller $field Field definition.
     * @param int $instanceid Company identifier.
     * @return bool
     */
    public function can_edit(field_controller $field, int $instanceid = 0): bool {
        $access = new company_access();
        return isset($this->get_available_field_types()[$field->get("type")])
            && ($instanceid ? $access->can_manage($instanceid, "managecompanies") : $access->can_create());
    }

    /**
     * Check company access for a field.
     *
     * @param field_controller $field Field definition.
     * @param int $instanceid Company identifier.
     * @return bool
     */
    public function can_view(field_controller $field, int $instanceid): bool {
        return (new company_access())->can_access($instanceid);
    }

    /**
     * Allow only simple field types without embedded files.
     *
     * @return array
     */
    public function get_available_field_types(): array {
        return array_intersect_key(parent::get_available_field_types(), array_flip([
            "text", "checkbox", "select", "date", "number",
        ]));
    }

    /**
     * Prevent embedded files in field descriptions in the shared context.
     *
     * @return array
     */
    public function get_description_text_options(): array {
        $options = parent::get_description_text_options();
        $options["maxfiles"] = 0;
        return $options;
    }
}
