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
 * Optional versioned Kopere Pay commercial integration.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate\commercial;

use local_kopere_pay\commercial\order_api;

/**
 * Detect the actual installed server-side API; no direct provider database access.
 */
final class kopere_pay_provider implements provider {
    /** @var order_api|null Optional real API with injected transport. */
    private ?order_api $api;

    /**
     * Default to the installed API; a real API can be supplied for isolated integration tests.
     *
     * @param order_api|null $api Real API instance.
     */
    public function __construct(?order_api $api = null) {
        $this->api = $api;
    }

    /**
     * Whether this exact API contract is supported, even if new checkout is disabled.
     *
     * @return bool
     */
    public function compatible(): bool {
        return (int)get_config("local_kopere_pay", "version") >= 2026121201
            && class_exists(order_api::class) && defined(order_api::class . "::VERSION") && order_api::VERSION === 1;
    }

    /**
     * Show current provider availability.
     *
     * @return string
     */
    public function status(): string {
        if (!get_config("local_kopere_pay", "version")) {
            return "commercial_provider_missing";
        }
        if (!$this->compatible()) {
            return "commercial_provider_incompatible";
        }
        return order_api::available() ? "commercial_provider_ready" : "commercial_provider_disabled";
    }

    /**
     * Authorize initiation separately from read-only reconciliation.
     *
     * @return bool
     */
    public function checkout_allowed(): bool {
        return $this->compatible() && order_api::available()
            && has_capability("local/kopere_pay:checkoutcommercial", \context_system::instance());
    }

    /**
     * Obtain the real versioned server API.
     *
     * @return order_api
     */
    public function api(): order_api {
        if (!$this->compatible()) {
            throw new \moodle_exception("commercial_provider_incompatible", "koperedashboard_corporate");
        }
        return $this->api ?? new order_api();
    }
}
