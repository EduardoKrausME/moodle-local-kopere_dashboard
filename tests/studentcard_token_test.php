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
 * Tests for student card verification.
 *
 * @package    local_kopere_dashboard
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_kopere_dashboard;

use advanced_testcase;
use koperedashboard_attest\helper\studentcard_helper;
use koperedashboard_attest\helper\studentcard_helper2;
use koperedashboard_attest\service\studentcard_token;
use koperedashboard_attest\validation;
use local_kopere_dashboard\api\subplugin_manager;

/**
 * Checks student card issuance, rejection and compatibility.
 *
 * @covers \koperedashboard_attest\service\studentcard_token
 * @covers \koperedashboard_attest\validation::resolve_issue
 * @covers \koperedashboard_attest\validation::validate
 * @covers \koperedashboard_attest\helper\studentcard_helper::build_validation_code
 * @covers \koperedashboard_attest\helper\studentcard_helper::decode_validation_code
 * @covers \koperedashboard_attest\helper\studentcard_helper2::build_validation_code
 * @covers \koperedashboard_attest\helper\studentcard_helper2::decode_validation_code
 */
final class studentcard_token_test extends advanced_testcase {
    /**
     * Exercise issued credentials and both helper implementations.
     *
     * @return void
     */
    public function test_issue_and_validate(): void {
        global $DB;
        $this->resetAfterTest(true);
        $student = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $this->setUser($student);

        $token = studentcard_helper::build_validation_code($student->id);
        $second = studentcard_helper2::build_validation_code($student->id);
        $this->assertNotSame($token, $second);
        $this->assertMatchesRegularExpression("/\Asc_[A-Za-z0-9_-]{12}[a-f0-9]{32}\z/", $token);

        $this->setGuestUser();
        $issue = validation::resolve_issue($token);
        $this->assertNotNull($issue);
        $this->assertEquals($course->id, $issue->courseid);
        $this->assertEquals($student->id, $issue->userid);
        $this->assertEquals(180 * DAYSECS, $issue->validuntil - $issue->timecreated);
        $this->assertSame(hash("sha256", $token), $issue->html);
        $this->assertSame(["userid" => (int) $student->id], studentcard_helper2::decode_validation_code($second));

        $last = substr($token, -1) === "a" ? "b" : "a";
        $this->assertNull(validation::resolve_issue(substr($token, 0, -1) . $last));
        $this->assertNull(validation::resolve_issue($issue->token));
        $this->assertNull(studentcard_token::resolve($token, (int) $issue->validuntil));

        $this->setUser($student);
        studentcard_token::revoke($student->id);
        $this->assertNull(validation::resolve_issue($token));
        $this->assertNull(validation::resolve_issue($second));
        $this->assertEquals(0, $DB->get_field("koperedashboard_attest_issue", "validuntil", ["id" => $issue->id]));
    }

    /**
     * Old student card codes and malformed inputs must never resolve.
     *
     * @return void
     */
    public function test_legacy_and_invalid_codes(): void {
        $this->resetAfterTest(true);
        $student = $this->getDataGenerator()->create_user();
        $this->setGuestUser();
        $old = bin2hex(json_encode(["userid" => $student->id]));
        foreach ([$old, strtoupper($old), "", "sc_invalid", str_repeat("a", 4096)] as $code) {
            $this->assertNull(validation::resolve_issue($code));
            $this->assertFalse(validation::validate($code));
            $this->assertNull(studentcard_helper::decode_validation_code($code));
            $this->assertNull(studentcard_helper2::decode_validation_code($code));
        }
    }

    /**
     * Issuance and revocation must not be accessible to unrelated users.
     *
     * @return void
     */
    public function test_unauthorised_issue(): void {
        $this->resetAfterTest(true);
        $student = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->setUser($other);
        $this->expectException(\moodle_exception::class);
        studentcard_token::issue($student->id);
    }

    /**
     * Reject unauthorised revocation.
     *
     * @return void
     */
    public function test_unauthorised_revoke(): void {
        $this->resetAfterTest(true);
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\moodle_exception::class);
        studentcard_token::revoke($student->id);
    }

    /**
     * Disabled verification and inactive enrolment must invalidate public cards.
     *
     * @return void
     */
    public function test_disabled_and_inactive_cards(): void {
        global $DB;
        $this->resetAfterTest(true);
        $student = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($student->id, $course->id);
        $this->setUser($student);
        $token = studentcard_token::issue($student->id);

        set_config("studentcardpublicvalidation", 0, "koperedashboard_attest");
        $this->assertNull(validation::resolve_issue($token));
        set_config("studentcardpublicvalidation", 1, "koperedashboard_attest");
        subplugin_manager::set_plugin_enabled("attest", false);
        $this->assertNull(validation::resolve_issue($token));
        subplugin_manager::set_plugin_enabled("attest", true);

        $DB->set_field("course", "visible", 0, ["id" => $course->id]);
        $this->assertNull(validation::resolve_issue($token));
        $DB->set_field("course", "visible", 1, ["id" => $course->id]);
        $DB->set_field("user", "suspended", 1, ["id" => $student->id]);
        $this->assertNull(validation::resolve_issue($token));
    }

    /**
     * Preserve valid persisted attestation tokens, but reject expired or altered ones.
     *
     * @return void
     */
    public function test_existing_attestation_tokens(): void {
        global $DB;
        $this->resetAfterTest(true);
        $student = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $now = time();
        $token = "AbCd1234EfGh";
        $id = $DB->insert_record("koperedashboard_attest_issue", (object) [
            "tplid" => 1,
            "courseid" => $course->id,
            "userid" => $student->id,
            "token" => $token,
            "timecreated" => $now,
            "validuntil" => $now + DAYSECS,
            "html" => "Test document",
            "htmlsha1" => sha1("Test document"),
        ]);
        $this->setGuestUser();
        $this->assertEquals($id, validation::resolve_issue($token)->id);
        $this->assertNull(validation::resolve_issue(strtolower($token)));
        $DB->set_field("koperedashboard_attest_issue", "validuntil", $now - 1, ["id" => $id]);
        $this->assertNull(validation::resolve_issue($token));
    }
}
