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
 * Corporate certificate authorization and optional integration tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use koperedashboard_corporate\certificate\certificatebeautiful_provider;
use koperedashboard_corporate\certificate\provider;
use koperedashboard_corporate\service\certificate_service;
use koperedashboard_corporate\service\class_service;
use koperedashboard_corporate\service\enrolment_service;
use koperedashboard_corporate\service\license_service;
use koperedashboard_corporate\service\member_service;

/**
 * Test scoped read-only certificate access with an optional native provider.
 *
 * @covers \koperedashboard_corporate\service\certificate_service
 * @covers \koperedashboard_corporate\certificate\certificatebeautiful_provider
 */
final class certificate_service_test extends advanced_testcase {
    /**
     * Prepare an owned enrolment through the existing corporate services.
     *
     * @param bool $completion Enable course completion.
     * @return array
     */
    private function fixture(bool $completion = true): array {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config("enablecompletion", 1);
        set_config("enrol_plugins_enabled", implode(",", array_unique(array_merge(array_keys(enrol_get_plugins(true)), ["self"]))));
        $course = $this->getDataGenerator()->create_course(["enablecompletion" => (int)$completion]);
        $company = (int)$DB->insert_record("koperedashboard_corp_company", (object)[
            "name" => "Company", "idnumber" => "ACADEMIC", "status" => 1,
            "timecreated" => time(), "timemodified" => time(),
        ]);
        $catalog = (int)$DB->insert_record("koperedashboard_corp_course", (object)[
            "companyid" => $company, "courseid" => $course->id, "status" => 1,
            "timecreated" => time(), "timemodified" => time(),
        ]);
        $class = (new class_service())->save($company, $catalog, 0, (object)[
            "name" => "Class", "idnumber" => "A", "description" => "", "capacity" => 30,
            "timestart" => 0, "timeend" => 0, "status" => 1,
        ], 0);
        (new license_service())->save($company, $catalog, 0, (object)[
            "quantity" => 30, "unlimited" => 0, "reusable" => 1, "validfrom" => 0, "validuntil" => 0, "status" => 1,
        ], bin2hex(random_bytes(32)), 0);
        $user = $this->getDataGenerator()->create_user();
        (new member_service())->set_active($company, (int)$user->id, true);
        $enrol = new enrolment_service();
        $enrol->confirm($enrol->plan($company, $catalog, $class, [(int)$user->id], "enrol"));
        return [$company, $catalog, $class, $course, $user];
    }


    /**
     * Missing provider returns an explicit empty state.
     */
    public function test_missing_provider(): void {
        [$company] = $this->fixture();
        $provider = $this->createMock(provider::class);
        $provider->method("available")->willReturn(false);
        $provider->expects($this->never())->method("issues");
        $result = (new certificate_service($provider))->listing($company, 0, 0, "", 0, 0, 0);
        $this->assertFalse($result["available"]);
        $this->assertSame(0, $result["total"]);
        $this->assertSame([], $result["rows"]);
    }

    /**
     * Filter issued records before counting and never expose the verification code.
     */
    public function test_filtered_indicators_and_revocation(): void {
        [$company, $catalog, $class, $course, $user] = $this->fixture();
        $cm = $this->getDataGenerator()->create_module("page", ["course" => $course->id]);
        $issue = (object)["id" => 91, "userid" => $user->id, "cmid" => $cm->cmid,
            "name" => "Certificate", "timecreated" => time(), "code" => "PRIVATE-CODE"];
        $other = clone $issue;
        $other->id = 92;
        $other->userid = $this->getDataGenerator()->create_user()->id;
        $provider = $this->createMock(provider::class);
        $provider->method("available")->willReturn(true);
        $provider->method("activities")->willReturn([$cm->cmid => true]);
        $provider->method("issues")->willReturn([$issue, $other]);
        $provider->method("permits")->willReturn(true);
        $provider->method("document")->willReturn(null);
        $provider->method("find")->willReturnOnConsecutiveCalls($issue, false);
        $service = new certificate_service($provider);
        $result = $service->listing($company, $catalog, $class, "", 0, 0, 0);
        $this->assertSame(1, $result["total"]);
        $this->assertSame(1, $result["people"]);
        $this->assertSame(1, $result["coursecount"]);
        $this->assertArrayNotHasKey("code", $result["rows"][0]);
        $this->assertFalse($result["rows"][0]["hasfile"]);
        $detail = $service->detail($company, $catalog, 91);
        $this->assertArrayNotHasKey("code", $detail);
        $this->expectException(\moodle_exception::class);
        $service->file($company, $catalog, 91);
    }

    /**
     * A foreign issue cannot be downloaded even if a provider returns it.
     */
    public function test_foreign_participant_denied(): void {
        [$company, $catalog, $class, $course] = $this->fixture();
        $provider = $this->createMock(provider::class);
        $provider->method("available")->willReturn(true);
        $provider->method("find")->willReturn((object)["id" => 93,
            "userid" => $this->getDataGenerator()->create_user()->id]);
        $provider->expects($this->never())->method("document");
        $this->expectException(\moodle_exception::class);
        (new certificate_service($provider))->file($company, $catalog, 93);
    }

    /**
     * Original files are unavailable for a stale issue, without issuing or generating anything.
     */
    public function test_stale_document_is_never_generated(): void {
        $provider = new certificatebeautiful_provider();
        $this->assertNull($provider->document((object)["version" => 10, "activitymodified" => 11, "code" => "X"]));
    }

    /**
     * Exercise the real issuer only when installed in the test environment.
     */
    public function test_optional_native_provider(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $provider = new certificatebeautiful_provider();
        if (!$provider->available()) {
            $this->markTestSkipped("Supported Certificate Beautiful module is not installed.");
        }
        $course = $this->getDataGenerator()->create_course();
        $this->assertSame([], $provider->activities((int)$course->id));
        $this->assertFalse($provider->find(PHP_INT_MAX, (int)$course->id));
    }

    /**
     * Authorized file access returns the original native file, not a copy.
     */
    public function test_original_file_and_revoked_issue(): void {
        global $DB;
        [$company, $catalog, $class, $course, $user] = $this->fixture();
        $cm = $this->getDataGenerator()->create_module("page", ["course" => $course->id]);
        $context = \context_module::instance($cm->cmid);
        $file = get_file_storage()->create_file_from_string([
            "contextid" => $context->id, "component" => "mod_certificatebeautiful",
            "filearea" => "certificate", "itemid" => $user->id, "filepath" => "/",
            "filename" => "ORIGINAL.pdf", "mimetype" => "application/pdf",
            "userid" => $user->id, "timecreated" => time(), "timemodified" => time(),
        ], "%PDF-1.4\n%%EOF");
        $issue = (object)["id" => 94, "userid" => $user->id, "cmid" => $cm->cmid,
            "name" => "Certificate", "timecreated" => time(), "code" => "ORIGINAL",
            "version" => 10, "activitymodified" => 10, "modelmodified" => 1];
        $adapter = new certificatebeautiful_provider();
        $this->assertSame((int)$file->get_id(), (int)$adapter->document($issue)->get_id());
        $provider = $this->createMock(provider::class);
        $provider->method("available")->willReturn(true);
        $provider->method("find")->willReturn($issue);
        $provider->method("permits")->willReturn(true);
        $provider->method("document")->willReturn($file);
        $service = new certificate_service($provider);
        $this->assertSame((int)$file->get_id(), (int)$service->file($company, $catalog, 94)->get_id());
        $DB->set_field("user", "suspended", 1, ["id" => $user->id]);
        $this->expectException(\moodle_exception::class);
        $service->file($company, $catalog, 94);
    }
}
