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
 * Central corporate authorization.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\access;

use context_system;
use koperedashboard_corporate\repository\company_repository;
use koperedashboard_corporate\repository\grant_repository;
use local_kopere_dashboard\api\subplugin_manager;
use moodle_exception;

/**
 * Enforces native capabilities and explicit company grants for the current session.
 */
final class company_access {
    /**
     * Entry capability.
     */
    public const VIEW = "koperedashboard/corporate:view";

    /**

     * Explicit global corporate administration capability.

     */
    public const MANAGE_ALL = "koperedashboard/corporate:manageall";

    /** Company administration capability. */
    public const MANAGE_COMPANIES = "koperedashboard/corporate:managecompanies";

    /** Manager delegation capability. */
    public const MANAGE_MANAGERS = "koperedashboard/corporate:managemanagers";

    /** Capability for managing company memberships. */
    public const MANAGE_USERS = "koperedashboard/corporate:manageusers";

    /** Capability for administering the company course catalogue. */
    public const MANAGE_CATALOG = "koperedashboard/corporate:managecatalog";

    /** Capability for managing company licence lots. */
    public const MANAGE_LICENSES = "koperedashboard/corporate:managelicenses";

    /** Capability for administering company classes. */
    public const MANAGE_CLASSES = "koperedashboard/corporate:manageclasses";

    /** Capability for scoped corporate enrolment management. */
    public const MANAGE_ENROLMENTS = "koperedashboard/corporate:manageenrolments";

    /** Capability for reading academic progress. */
    public const VIEW_PROGRESS = "koperedashboard/corporate:viewprogress";

    /** Capability for reading authorized grades. */
    public const VIEW_GRADES = "koperedashboard/corporate:viewgrades";

    /** Capability for corporate manageoffers. */
    public const MANAGE_OFFERS = "koperedashboard/corporate:manageoffers";

    /** Capability for corporate purchaselicenses. */
    public const PURCHASE_LICENSES = "koperedashboard/corporate:purchaselicenses";

    /** Capability for corporate vieworders. */
    public const VIEW_ORDERS = "koperedashboard/corporate:vieworders";

    /** Capability for managing opt-in company notifications. */
    public const MANAGE_NOTIFICATIONS = "koperedashboard/corporate:managenotifications";

    /** Capability for exporting authorized reports. */
    public const EXPORT_REPORTS = "koperedashboard/corporate:exportreports";

    /** Capability for reading existing issued certificates. */
    public const VIEW_CERTIFICATES = "koperedashboard/corporate:viewcertificates";

    /**
     * Check the current session and the module entry capability.
     *
     * @return bool
     */
    public function can_view(): bool {
        global $DB, $USER;
        return isloggedin() && !isguestuser()
            && subplugin_manager::is_plugin_enabled("koperedashboard_corporate")
            && $DB->record_exists("user", ["id" => $USER->id, "deleted" => 0, "suspended" => 0, "confirmed" => 1])
            && has_capability(self::VIEW, context_system::instance());
    }

    /**
     * Check explicit global corporate access, including the normal Moodle site administrator override.
     *
     * @return bool
     */
    public function is_global_manager(): bool {
        return $this->can_view() && has_capability(self::MANAGE_ALL, context_system::instance());
    }

    /**
     * Check access to a company. Unknown and unauthorized identifiers are indistinguishable.
     *
     * @param int $companyid Company identifier.
     * @return bool
     */
    public function can_access(int $companyid): bool {
        global $USER;
        if ($companyid <= 0 || !$this->can_view()) {
            return false;
        }
        if ($this->is_global_manager()) {
            return (new company_repository())->exists($companyid, false);
        }
        return (new grant_repository())->has_grant((int)$USER->id, $companyid, "view");
    }

    /**
     * Require access to a company.
     *
     * @param int $companyid Company identifier.
     */
    public function require_access(int $companyid): void {
        if (!$this->can_access($companyid)) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
    }

    /**
     * Check a supported company operation.
     *
     * @param int $companyid Company identifier.
     * @param string $permission Operation key.
     * @return bool
     */
    public function can_manage(int $companyid, string $permission): bool {
        if ($permission === "view") {
            return $this->can_access($companyid);
        }
        if (!$this->can_access($companyid)) {
            return false;
        }
        $capabilities = self::operation_capabilities();
        if (!isset($capabilities[$permission])) {
            return false;
        }
        global $USER;
        return has_capability($capabilities[$permission], context_system::instance())
            && ($this->is_global_manager()
                || (new grant_repository())->has_grant((int)$USER->id, $companyid, $permission));
    }

    /**
     * Require a supported operation.
     *
     * @param int $companyid Company identifier.
     * @param string $permission Operation key.
     */
    public function require_permission(int $companyid, string $permission): void {
        if (!$this->can_manage($companyid, $permission)) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
    }

    /**
     * Return company identifiers visible to the current session.
     *
     * @return int[]
     */
    public function get_allowed_company_ids(): array {
        global $USER;
        if (!$this->can_view()) {
            return [];
        }
        if ($this->is_global_manager()) {
            return (new company_repository())->all_ids();
        }
        return (new grant_repository())->company_ids((int)$USER->id, "view");
    }

    /**
     * Check a membership resource using its identifier and the requested company.
     * Only explicitly supported resource types may be inspected.
     *
     * @param int $companyid Company identifier.
     * @param string $resource Resource type.
     * @param int $resourceid Resource identifier.
     * @return bool
     */
    public function can_access_resource(int $companyid, string $resource, int $resourceid): bool {
        global $DB;
        if ($resourceid <= 0 || !$this->can_access($companyid)) {
            return false;
        }
        if ($resource === "member") {
            return $DB->record_exists("koperedashboard_corp_member", ["id" => $resourceid, "companyid" => $companyid]);
        }
        if ($resource === "course") {
            return $this->can_manage($companyid, "managecatalog")
                && (new \koperedashboard_corporate\repository\catalog_repository())->visible_link($companyid, $resourceid);
        }
        // Grant identifiers are not exposed as external resources.
        return false;
    }

    /**
     * Check whether the actor can create companies or configure shared fields.
     *
     * @return bool
     */
    public function can_create(): bool {
        return $this->is_global_manager() && has_capability(self::MANAGE_COMPANIES, context_system::instance());
    }

    /**
     * Require global corporate company administration.
     */
    public function require_create(): void {
        if (!$this->can_create()) {
            throw new moodle_exception("accessdenied", "koperedashboard_corporate");
        }
    }

    /**
     * Return the allowlist of implemented company operations.
     *
     * @return array
     */
    public static function operation_capabilities(): array {
        return [
            "view" => self::VIEW,
            "managecompanies" => self::MANAGE_COMPANIES,
            "managemanagers" => self::MANAGE_MANAGERS,
            "manageusers" => self::MANAGE_USERS,
            "managecatalog" => self::MANAGE_CATALOG,
            "managelicenses" => self::MANAGE_LICENSES,
            "manageclasses" => self::MANAGE_CLASSES,
            "manageenrolments" => self::MANAGE_ENROLMENTS,
            "viewprogress" => self::VIEW_PROGRESS,
            "viewgrades" => self::VIEW_GRADES,
            "viewcertificates" => self::VIEW_CERTIFICATES,
            "exportreports" => self::EXPORT_REPORTS,
            "managenotifications" => self::MANAGE_NOTIFICATIONS,
            "manageoffers" => self::MANAGE_OFFERS,
            "purchaselicenses" => self::PURCHASE_LICENSES,
            "vieworders" => self::VIEW_ORDERS,
        ];
    }
}
