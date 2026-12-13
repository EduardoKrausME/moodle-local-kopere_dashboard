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
 * Commercial requests, exact money and fail-closed optional provider tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\commercial\kopere_pay_provider;
use koperedashboard_corporate\commercial\money;
use koperedashboard_corporate\repository\commercial_repository;
use koperedashboard_corporate\service\commercial_service;

/**
 * Verify non-payable commercial requests without initiating any transaction.
 *
 * @covers \koperedashboard_corporate\commercial\money
 * @covers \koperedashboard_corporate\commercial\access
 * @covers \koperedashboard_corporate\commercial\kopere_pay_provider
 * @covers \koperedashboard_corporate\repository\commercial_repository
 * @covers \koperedashboard_corporate\service\commercial_service
 * @covers \koperedashboard_corporate\privacy\provider
 */
final class commercial_service_test extends advanced_testcase {
    /**
     * Create a scoped commercial offer.
     *
     * @param string $code Company code.
     * @return array
     */
    private function fixture(string $code = "A"): array {
        global $DB;
        $company = (int)$DB->insert_record("koperedashboard_corp_company", (object)[
            "name" => $code, "idnumber" => $code, "status" => 1, "timecreated" => time(), "timemodified" => time(),
        ]);
        $course = $this->getDataGenerator()->create_course();
        $catalog = (int)$DB->insert_record("koperedashboard_corp_course", (object)[
            "companyid" => $company, "courseid" => $course->id, "status" => 1,
            "timecreated" => time(), "timemodified" => time(),
        ]);
        $offer = (new commercial_service())->save_offer($company, $catalog, $this->terms("49.90"), 0);
        return [$company, $catalog, $offer, $course];
    }

    /**
     * Return valid offer terms.
     *
     * @param string $price Price.
     * @return \stdClass
     */
    private function terms(string $price): \stdClass {
        return (object)["currency" => "BRL", "price" => $price, "minquantity" => 1, "maxquantity" => 100,
            "validdays" => 365, "reusable" => 1, "status" => 1];
    }

    /**
     * Prices use exact integer cents and locale-safe decimal separators.
     */
    public function test_exact_money(): void {
        $this->assertSame(4990, money::parse("49,90", "BRL"));
        $this->assertSame(4990, money::parse("49.90", "BRL"));
        $this->assertSame(14970, money::total(4990, 3));
        $this->assertSame("149.70", money::decimal(14970));
    }

    /**
     * Unsupported currency cannot silently become BRL.
     */
    public function test_unsupported_currency(): void {
        $this->expectException(\moodle_exception::class);
        money::parse("10.00", "USD");
    }

    /**
     * Reject excessive amount before multiplication.
     */
    public function test_amount_limit(): void {
        $this->expectException(\moodle_exception::class);
        money::total(money::MAX_MINOR, 2);
    }

    /**
     * Request replay preserves original terms across later offer changes.
     */
    public function test_snapshot_replay_and_cancellation(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$company, $catalog] = $this->fixture();
        $service = new commercial_service();
        $key = bin2hex(random_bytes(32));
        $order = $service->request($company, $catalog, 3, 1, $key);
        $this->assertSame($order, $service->request($company, $catalog, 3, 1, $key));
        $service->save_offer($company, $catalog, $this->terms("59.90"), 1);
        $this->assertSame($order, $service->request($company, $catalog, 3, 1, $key));
        $record = (new commercial_repository())->order($company, $order);
        $this->assertEquals(14970, $record->totalminor);
        $this->assertEquals(commercial_service::BLOCKED, $record->status);
        $service->cancel($company, $order);
        $service->cancel($company, $order);
        $this->assertEquals(commercial_service::CANCELLED, (new commercial_repository())->order($company, $order)->status);
        $this->assertEquals(0, $DB->count_records("koperedashboard_corp_license"));
        $this->assertEquals(0, $DB->count_records("koperedashboard_corp_alloc"));
        $this->assertEquals(0, $DB->count_records("koperedashboard_corp_enrol"));
    }

    /**
     * A new request cannot use a stale price revision.
     */
    public function test_stale_offer(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$company, $catalog] = $this->fixture();
        $service = new commercial_service();
        $service->save_offer($company, $catalog, $this->terms("59.90"), 1);
        $this->expectException(\moodle_exception::class);
        $service->request($company, $catalog, 3, 1, bin2hex(random_bytes(32)));
    }

    /**
     * Two tabs cannot register equivalent open requests with different tokens.
     */
    public function test_duplicate_request(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$company, $catalog] = $this->fixture();
        $service = new commercial_service();
        $service->request($company, $catalog, 3, 1, bin2hex(random_bytes(32)));
        $this->expectException(\moodle_exception::class);
        $service->request($company, $catalog, 3, 1, bin2hex(random_bytes(32)));
    }

    /**
     * Foreign order identifiers are rejected even for global actors using a wrong company.
     */
    public function test_wrong_company(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$company, $catalog] = $this->fixture();
        [$other] = $this->fixture("B");
        $order = (new commercial_service())->request($company, $catalog, 3, 1, bin2hex(random_bytes(32)));
        $this->expectException(\moodle_exception::class);
        (new commercial_repository())->order($other, $order);
    }

    /**
     * Delegated purchasers cannot administer commercial prices or see other buyers.
     */
    public function test_delegated_buyer(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$company, $catalog] = $this->fixture();
        (new commercial_service())->request($company, $catalog, 2, 1, bin2hex(random_bytes(32)));
        $buyer = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        $context = \context_system::instance();
        foreach ([company_access::VIEW, company_access::MANAGE_CATALOG, company_access::MANAGE_LICENSES,
                company_access::PURCHASE_LICENSES, company_access::MANAGE_OFFERS, "moodle/category:viewcourselist"] as $cap) {
            assign_capability($cap, CAP_ALLOW, $role, $context->id);
        }
        role_assign($role, $buyer->id, $context->id);
        foreach (["view", "managecatalog", "managelicenses", "purchaselicenses", "manageoffers"] as $permission) {
            $DB->insert_record("koperedashboard_corp_grant", (object)["companyid" => $company, "userid" => $buyer->id,
                "permission" => $permission, "status" => 1, "timecreated" => time(), "timemodified" => time()]);
        }
        $this->setUser($buyer);
        $id = (new commercial_service())->request($company, $catalog, 3, 1, bin2hex(random_bytes(32)));
        $result = (new commercial_repository())->page($company, "orders", "", -1, 0);
        $this->assertSame(1, $result["total"]);
        $this->assertEquals($id, $result["rows"][0]->id);
        $this->expectException(\moodle_exception::class);
        (new commercial_service())->save_offer($company, $catalog, $this->terms("1.00"), 1);
    }

    /**
     * Optional provider reports a known compatibility state.
     */
    public function test_provider_compatibility_state(): void {
        $this->resetAfterTest();
        $provider = new kopere_pay_provider();
        if (!get_config("local_kopere_pay", "version")) {
            $this->assertSame("commercial_provider_missing", $provider->status());
        } else if (!$provider->compatible()) {
            $this->assertSame("commercial_provider_incompatible", $provider->status());
        } else {
            set_config("commercialenabled", 0, "local_kopere_pay");
            $this->assertSame("commercial_provider_disabled", $provider->status());
            $this->assertFalse($provider->checkout_allowed());
        }
    }

    /**
     * Personal erasure removes unpaid requests while preserving the corporate offer.
     */
    public function test_privacy_erasure(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$company, $catalog, $offer] = $this->fixture();
        $buyer = clone $USER;
        $id = (new commercial_service())->request($company, $catalog, 3, 1, bin2hex(random_bytes(32)));
        $approved = new \core_privacy\local\request\approved_contextlist($buyer, "koperedashboard_corporate",
            [\context_system::instance()->id]);
        \koperedashboard_corporate\privacy\provider::delete_data_for_user($approved);
        $this->assertFalse($DB->record_exists("koperedashboard_corp_order", ["id" => $id]));
        $this->assertTrue($DB->record_exists("koperedashboard_corp_offer", ["id" => $offer]));
    }
}
