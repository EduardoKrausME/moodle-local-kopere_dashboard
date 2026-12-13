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
 * Invitation token lifecycle tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use koperedashboard_corporate\service\invite_service;

/**
 * Test account-bound invitation redemption without sending email.
 *
 * @covers \koperedashboard_corporate\service\invite_service
 */
final class invite_service_test extends advanced_testcase {
    /**
     * Reject another account and replay after successful redemption.
     */
    public function test_account_binding_and_replay(): void {
        global $DB;
        $this->resetAfterTest();
        // Exercise real delegated rollback, not PHPUnit's wrapping transaction.
        $this->preventResetByRollback();
        $this->setAdminUser();
        $target = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $companyid = $DB->insert_record("koperedashboard_corp_company", (object)[
            "name" => "Example", "idnumber" => "EXAMPLE", "status" => 1,
            "timecreated" => time(), "timemodified" => time(),
        ]);
        $token = bin2hex(random_bytes(32));
        $inviteid = $DB->insert_record("koperedashboard_corp_invite", (object)[
            "companyid" => $companyid, "userid" => $target->id, "tokenhash" => hash("sha256", $token),
            "status" => 0, "timecreated" => time(), "timemodified" => time(), "timeexpires" => time() + 600,
        ]);
        $service = new invite_service();
        $this->setUser($other);
        try {
            $service->accept($token);
            $this->fail("Expected account binding protection.");
        } catch (\moodle_exception $exception) {
            $this->assertSame("invalidinvite", $exception->errorcode);
        }
        $this->setUser($target);
        $service->accept($token);
        $this->assertEquals(1, $DB->get_field("koperedashboard_corp_invite", "status", ["id" => $inviteid]));
        $this->assertTrue($DB->record_exists("koperedashboard_corp_member",
            ["companyid" => $companyid, "userid" => $target->id, "status" => 1]));
        $this->expectException(\moodle_exception::class);
        $service->accept($token);
    }
}
