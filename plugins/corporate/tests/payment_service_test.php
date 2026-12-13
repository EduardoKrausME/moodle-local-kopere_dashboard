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
 * Corporate settlement correlation and preservation regression tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use koperedashboard_corporate\commercial\order_state;
use koperedashboard_corporate\service\commercial_service;
use koperedashboard_corporate\service\member_service;
use koperedashboard_corporate\service\payment_service;

/**
 * Exercise corporate persistence using simulated verified provider snapshots, never real payments.
 *
 * @covers \koperedashboard_corporate\commercial\order_state
 * @covers \koperedashboard_corporate\service\payment_service
 * @covers \koperedashboard_corporate\service\license_service
 * @covers \koperedashboard_corporate\commercial\kopere_pay_provider
 */
final class payment_service_test extends advanced_testcase {
    /**
     * Create an authorized immutable request.
     *
     * @return \stdClass
     */
    private function fixture(): \stdClass {
        global $DB;
        $now = time();
        $company = (int)$DB->insert_record("koperedashboard_corp_company", (object)[
            "name" => "Test company", "idnumber" => "TEST", "status" => 1, "timecreated" => $now, "timemodified" => $now,
        ]);
        $course = $this->getDataGenerator()->create_course();
        $catalog = (int)$DB->insert_record("koperedashboard_corp_course", (object)[
            "companyid" => $company, "courseid" => $course->id, "status" => 1,
            "timecreated" => $now, "timemodified" => $now,
        ]);
        $service = new commercial_service();
        $service->save_offer($company, $catalog, (object)["currency" => "BRL", "price" => "49.90",
            "minquantity" => 1, "maxquantity" => 100, "validdays" => 365, "reusable" => 1, "status" => 1], 0);
        $id = $service->request($company, $catalog, 3, 1, bin2hex(random_bytes(32)));
        $DB->set_field("koperedashboard_corp_order", "status", order_state::PENDING, ["id" => $id]);
        return $DB->get_record("koperedashboard_corp_order", ["id" => $id], "*", MUST_EXIST);
    }

    /**
     * Return a simulated trusted provider response.
     *
     * @param \stdClass $order Order.
     * @return \stdClass
     */
    private function snapshot(\stdClass $order): \stdClass {
        return (object)["source" => "koperedashboard_corporate", "reference" => $order->requestkey,
            "fingerprint" => order_state::fingerprint($order), "currency" => "BRL",
            "amountminor" => (int)$order->totalminor, "status" => "paid", "sandbox" => false, "paidat" => time()];
    }

    /**
     * Invoke only the internal persistence boundary under the real corporate lock.
     *
     * @param int $id Order.
     * @param \stdClass $snapshot Simulated trusted response.
     */
    private function apply(int $id, \stdClass $snapshot): void {
        (new member_service())->locked(static function() use ($id, $snapshot) {
            global $DB;
            $order = $DB->get_record("koperedashboard_corp_order", ["id" => $id], "*", MUST_EXIST);
            $method = new \ReflectionMethod(payment_service::class, "apply");
            $method->setAccessible(true);
            $method->invoke(new payment_service(), $order, $snapshot);
        });
    }

    /**
     * A receipt grants exactly one lot; refund disables it without creating or removing enrolments.
     */
    public function test_grant_and_refund(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $order = $this->fixture();
        $snapshot = $this->snapshot($order);
        $this->apply((int)$order->id, $snapshot);
        $this->apply((int)$order->id, $snapshot);
        $this->assertEquals(1, $DB->count_records("koperedashboard_corp_license"));
        $fresh = $DB->get_record("koperedashboard_corp_order", ["id" => $order->id]);
        $this->assertEquals(order_state::GRANTED, $fresh->status);
        $lot = $DB->get_record("koperedashboard_corp_license", ["id" => $fresh->licenseid]);
        $this->assertEquals(3, $lot->quantity);
        $this->assertEquals(1, $lot->status);
        $this->assertEquals(0, $DB->count_records("koperedashboard_corp_enrol"));
        $snapshot->status = "refunded";
        $this->apply((int)$order->id, $snapshot);
        $this->assertEquals(0, $DB->get_field("koperedashboard_corp_license", "status", ["id" => $lot->id]));
        $snapshot->status = "paid";
        $this->apply((int)$order->id, $snapshot);
        $this->assertEquals(0, $DB->get_field("koperedashboard_corp_license", "status", ["id" => $lot->id]));
        $this->assertEquals(1, $DB->count_records("koperedashboard_corp_license"));
    }

    /**
     * No grant for sandbox, mismatched amount or another source reference.
     */
    public function test_sandbox_and_mismatch(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $order = $this->fixture();
        $snapshot = $this->snapshot($order);
        $snapshot->sandbox = true;
        $snapshot->status = "testpaid";
        $this->apply((int)$order->id, $snapshot);
        $this->assertEquals(0, $DB->count_records("koperedashboard_corp_license"));
        $snapshot->sandbox = false;
        $snapshot->status = "paid";
        $snapshot->amountminor++;
        $this->apply((int)$order->id, $snapshot);
        $this->assertEquals(0, $DB->count_records("koperedashboard_corp_license"));
        $this->assertEquals(order_state::REVIEW,
            $DB->get_field("koperedashboard_corp_order", "status", ["id" => $order->id]));
        $snapshot = $this->snapshot($order);
        $snapshot->reference = str_repeat("a", 64);
        $this->assertFalse(order_state::matches($order, $snapshot));
    }

    /**
     * A paid lot cannot be manually edited or reactivated after a financial dispute.
     */
    public function test_paid_lot_edit_denied(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $order = $this->fixture();
        $snapshot = $this->snapshot($order);
        $this->apply((int)$order->id, $snapshot);
        $fresh = $DB->get_record("koperedashboard_corp_order", ["id" => $order->id]);
        $lot = $DB->get_record("koperedashboard_corp_license", ["id" => $fresh->licenseid]);
        $this->expectException(\moodle_exception::class);
        (new \koperedashboard_corporate\service\license_service())->save(
            (int)$order->companyid, (int)$order->catalogid, (int)$lot->id, $lot, bin2hex(random_bytes(32)),
            (int)$lot->revision);
    }

    /**
     * A refund leaves the owned user enrolment, group membership and allocation intact.
     */
    public function test_refund_preserves_existing_enrolment(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config("enrol_plugins_enabled", implode(",", array_unique(array_merge(array_keys(enrol_get_plugins(true)), ["self"]))));
        $order = $this->fixture();
        $snapshot = $this->snapshot($order);
        $this->apply((int)$order->id, $snapshot);
        $company = (int)$order->companyid;
        $catalog = (int)$order->catalogid;
        $class = (new \koperedashboard_corporate\service\class_service())->save($company, $catalog, 0, (object)[
            "name" => "Test class", "idnumber" => "TEST", "description" => "", "capacity" => 3,
            "timestart" => 0, "timeend" => 0, "status" => 1,
        ], 0);
        $student = $this->getDataGenerator()->create_user();
        (new member_service())->set_active($company, (int)$student->id, true);
        $enrol = new \koperedashboard_corporate\service\enrolment_service();
        $enrol->confirm($enrol->plan($company, $catalog, $class, [(int)$student->id], "enrol"));
        $binding = $DB->get_record("koperedashboard_corp_enrol", ["companyid" => $company, "userid" => $student->id]);
        $allocation = $DB->get_record("koperedashboard_corp_alloc", ["id" => $binding->allocid]);
        $native = $DB->get_record("user_enrolments", ["id" => $binding->ueid]);
        $group = $DB->get_record("groups_members", ["component" => "koperedashboard_corporate", "itemid" => $binding->id]);
        $snapshot->status = "refunded";
        $this->apply((int)$order->id, $snapshot);
        $this->assertEquals($binding, $DB->get_record("koperedashboard_corp_enrol", ["id" => $binding->id]));
        $this->assertEquals($allocation, $DB->get_record("koperedashboard_corp_alloc", ["id" => $allocation->id]));
        $this->assertEquals($native, $DB->get_record("user_enrolments", ["id" => $native->id]));
        $this->assertEquals($group, $DB->get_record("groups_members", ["id" => $group->id]));
    }

    /**
     * Do not grant while the corporate subplugin is disabled; reconcile after enabling it again.
     */
    public function test_disabled_subplugin_defers_grant(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $order = $this->fixture();
        $snapshot = $this->snapshot($order);
        \local_kopere_dashboard\api\subplugin_manager::set_plugin_enabled("koperedashboard_corporate", false);
        $this->apply((int)$order->id, $snapshot);
        $this->assertEquals(0, $DB->count_records("koperedashboard_corp_license"));
        $this->assertEquals(order_state::WAITING_GRANT,
            $DB->get_field("koperedashboard_corp_order", "status", ["id" => $order->id]));
        \local_kopere_dashboard\api\subplugin_manager::set_plugin_enabled("koperedashboard_corporate", true);
        $this->apply((int)$order->id, $snapshot);
        $this->assertEquals(1, $DB->count_records("koperedashboard_corp_license"));
    }

    /**
     * A contradictory sandbox receipt or future settlement timestamp cannot grant a lot.
     */
    public function test_invalid_settlement_state(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $order = $this->fixture();
        $snapshot = $this->snapshot($order);
        $snapshot->sandbox = true;
        $this->apply((int)$order->id, $snapshot);
        $this->assertEquals(order_state::REVIEW,
            $DB->get_field("koperedashboard_corp_order", "status", ["id" => $order->id]));
        $snapshot->sandbox = false;
        $snapshot->paidat = time() + DAYSECS;
        $this->apply((int)$order->id, $snapshot);
        $this->assertEquals(0, $DB->count_records("koperedashboard_corp_license"));
    }

    /**
     * Exercise both real order services with only the external gateway simulated.
     */
    public function test_integrated_gateway_lifecycle(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $provider = new \koperedashboard_corporate\commercial\kopere_pay_provider();
        if (!$provider->compatible()) {
            $this->markTestSkipped("Compatible Kopere Pay is not installed.");
        }
        // This is a simulated live receipt, not a real gateway operation.
        set_config("commercialenabled", 1, "local_kopere_pay");
        set_config("commerciallive", 1, "local_kopere_pay");
        set_config("kopere_pay-habilitar-MeioAsaasBoleto", 1, "local_kopere_dashboard");
        set_config("kopere_pay-meioasaas-apikey", "fixture-not-real-api-key", "local_kopere_dashboard");
        set_config("kopere_pay-meioasaas-sandbox", 0, "local_kopere_dashboard");
        $order = $this->fixture();
        $gateway = $this->createMock(\local_kopere_pay\commercial\asaas_gateway::class);
        $gateway->method("customer")->willReturn("cus_ci_fixture");
        $remote = "PENDING";
        $response = static function($record) use (&$remote) {
            return (object)["id" => "pay_ci_fixture", "externalReference" => $record->externalref,
                "customer" => "cus_ci_fixture", "value" => 149.70, "billingType" => "PIX",
                "status" => $remote, "paymentDate" => gmdate("Y-m-d"),
                "invoiceUrl" => "https://www.asaas.com/i/ci_fixture"];
        };
        $gateway->expects($this->once())->method("create")->willReturnCallback($response);
        $gateway->method("find")->willReturnCallback($response);
        $gateway->expects($this->once())->method("refund")->willReturnCallback(static function() use (&$remote) {
            $remote = "REFUNDED";
        });
        $api = new \local_kopere_pay\commercial\order_api($gateway);
        $service = new payment_service(new \koperedashboard_corporate\commercial\kopere_pay_provider($api));
        $this->assertSame("https://www.asaas.com/i/ci_fixture",
            $service->checkout((int)$order->companyid, (int)$order->id));
        $this->assertEquals(0, $DB->count_records("koperedashboard_corp_license"));
        $remote = "RECEIVED";
        $service->reconcile((int)$order->id);
        $service->reconcile((int)$order->id);
        $fresh = $DB->get_record("koperedashboard_corp_order", ["id" => $order->id], "*", MUST_EXIST);
        $this->assertEquals(order_state::GRANTED, $fresh->status);
        $this->assertEquals(1, $DB->count_records("koperedashboard_corp_license"));
        $this->assertEquals(0, $DB->count_records("koperedashboard_corp_enrol"));
        // Distribute one paid licence through the native academic workflow before refund.
        set_config("enrol_plugins_enabled",
            implode(",", array_unique(array_merge(array_keys(enrol_get_plugins(true)), ["self"]))));
        $company = (int)$order->companyid;
        $catalog = (int)$order->catalogid;
        $class = (new \koperedashboard_corporate\service\class_service())->save($company, $catalog, 0, (object)[
            "name" => "CI class", "idnumber" => "CI", "description" => "", "capacity" => 3,
            "timestart" => 0, "timeend" => 0, "status" => 1,
        ], 0);
        $student = $this->getDataGenerator()->create_user();
        (new member_service())->set_active($company, (int)$student->id, true);
        $enrol = new \koperedashboard_corporate\service\enrolment_service();
        $enrol->confirm($enrol->plan($company, $catalog, $class, [(int)$student->id], "enrol"));
        $binding = $DB->get_record("koperedashboard_corp_enrol",
            ["companyid" => $company, "userid" => $student->id], "*", MUST_EXIST);
        $allocation = $DB->get_record("koperedashboard_corp_alloc", ["id" => $binding->allocid], "*", MUST_EXIST);
        $native = $DB->get_record("user_enrolments", ["id" => $binding->ueid], "*", MUST_EXIST);
        $group = $DB->get_record("groups_members",
            ["component" => "koperedashboard_corporate", "itemid" => $binding->id], "*", MUST_EXIST);
        $service->refund((int)$order->companyid, (int)$order->id);
        $this->assertEquals(order_state::REFUNDED,
            $DB->get_field("koperedashboard_corp_order", "status", ["id" => $order->id]));
        $this->assertEquals(0, $DB->get_field("koperedashboard_corp_license", "status", ["id" => $fresh->licenseid]));
        $this->assertEquals(1, $DB->count_records("koperedashboard_corp_license"));
        $this->assertEquals(1, $DB->count_records("koperedashboard_corp_enrol"));
        $this->assertEquals($binding, $DB->get_record("koperedashboard_corp_enrol", ["id" => $binding->id]));
        $this->assertEquals($allocation, $DB->get_record("koperedashboard_corp_alloc", ["id" => $allocation->id]));
        $this->assertEquals($native, $DB->get_record("user_enrolments", ["id" => $native->id]));
        $this->assertEquals($group, $DB->get_record("groups_members", ["id" => $group->id]));
    }
}
