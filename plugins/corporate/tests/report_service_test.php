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
 * Report isolation and safe export tests.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace koperedashboard_corporate;

use advanced_testcase;
use koperedashboard_corporate\access\company_access;
use koperedashboard_corporate\export\report_exporter;
use koperedashboard_corporate\export\certificate_archive;
use koperedashboard_corporate\report\registry;
use koperedashboard_corporate\service\report_service;

/**
 * Verify report scope, column selection and spreadsheet protection.
 *
 * @covers \koperedashboard_corporate\service\report_service
 * @covers \koperedashboard_corporate\export\private_download
 * @covers \koperedashboard_corporate\report\registry
 * @covers \koperedashboard_corporate\export\report_exporter
 * @covers \koperedashboard_corporate\export\certificate_archive
 * @covers \koperedashboard_corporate\report\columns
 */
final class report_service_test extends advanced_testcase {
    /**
     * Create company and member fixtures.
     *
     * @param string $code Identifier.
     * @param string $name First name.
     * @return int
     */
    private function fixture(string $code, string $name): int {
        global $DB;
        $company = (int)$DB->insert_record("koperedashboard_corp_company", (object)[
            "name" => $code, "idnumber" => $code, "status" => 1, "timecreated" => time(), "timemodified" => time(),
        ]);
        $user = $this->getDataGenerator()->create_user(["firstname" => $name]);
        $DB->insert_record("koperedashboard_corp_member", (object)["companyid" => $company, "userid" => $user->id,
            "status" => 1, "timecreated" => time(), "timemodified" => time()]);
        return $company;
    }

    /**
     * Only selected authorized fields and company members are returned.
     */
    public function test_scope_and_columns(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $this->fixture("A", "Alice");
        $this->fixture("B", "Bob");
        $service = new report_service();
        $result = $service->snapshot("members", ["companyid" => $company], ["name"], true);
        $this->assertSame(1, $result["total"]);
        $this->assertSame(["name"], array_keys($result["rows"][0]));
        $this->assertStringContainsString("Alice", $result["rows"][0]["name"]);
        $this->expectException(\moodle_exception::class);
        $service->snapshot("members", ["companyid" => $company], ["email"], true);
    }

    /**
     * Export permission does not confer permission to the underlying source.
     */
    public function test_export_is_not_source_permission(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $this->fixture("A", "Alice");
        $actor = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        $context = \context_system::instance();
        foreach ([company_access::VIEW, company_access::EXPORT_REPORTS] as $capability) {
            assign_capability($capability, CAP_ALLOW, $role, $context->id);
        }
        role_assign($role, $actor->id, $context->id);
        foreach (["view", "exportreports"] as $permission) {
            $DB->insert_record("koperedashboard_corp_grant", (object)["companyid" => $company, "userid" => $actor->id,
                "permission" => $permission, "status" => 1, "timecreated" => time(), "timemodified" => time()]);
        }
        $this->setUser($actor);
        $this->assertSame([], (new registry())->options($company));
        $this->expectException(\moodle_exception::class);
        (new report_service())->snapshot("members", ["companyid" => $company], [], true);
    }

    /**
     * Formula injection and zero are handled as distinct cases.
     */
    public function test_formula_protection(): void {
        foreach (["=1+1", " +1", "-1+2", "@SUM(1)", "\t=1", "\rtext", "\u{00A0}=1"] as $input) {
            $this->assertSame("'" . $input, report_exporter::spreadsheet_cell($input));
        }
        $this->assertSame("0", report_exporter::spreadsheet_cell("0"));
        $this->assertSame("Alice", report_exporter::spreadsheet_cell("Alice"));
    }

    /**
     * Invalid combinations cannot silently broaden a selection.
     */
    public function test_reject_inapplicable_filter(): void {
        $this->expectException(\moodle_exception::class);
        (new report_service())->filters("members", ["companyid" => 1, "catalogid" => 2]);
    }

    /**
     * Empty report remains an authorized empty selection.
     */
    public function test_empty_report(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $this->fixture("A", "Alice");
        $report = (new report_service())->snapshot("members", ["companyid" => $company, "query" => "not found"], []);
        $this->assertSame(0, $report["total"]);
        $this->assertSame([], $report["rows"]);
    }

    /**
     * Generate each real Moodle dataformat into a private request directory.
     */
    public function test_native_export_formats(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $this->fixture("A", "Alice");
        $exporter = new report_exporter();
        foreach (["csv", "excel", "pdf"] as $format) {
            $path = $exporter->generate("members", ["companyid" => $company], ["name"], $format);
            try {
                $this->assertFileExists($path);
                $this->assertGreaterThan(0, filesize($path));
                $content = file_get_contents($path);
                if ($format === "csv") {
                    $this->assertStringContainsString("Alice", $content);
                } else if ($format === "excel") {
                    $this->assertStringStartsWith("PK", $content);
                } else {
                    $this->assertStringStartsWith("%PDF", $content);
                }
            } finally {
                unlink($path);
            }
            $this->assertFileDoesNotExist($path);
        }
    }

    /**
     * Revoking the export grant blocks generation even when source access remains.
     */
    public function test_export_grant_revocation(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $this->fixture("A", "Alice");
        $actor = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        $context = \context_system::instance();
        foreach ([company_access::VIEW, company_access::EXPORT_REPORTS, company_access::MANAGE_USERS] as $capability) {
            assign_capability($capability, CAP_ALLOW, $role, $context->id);
        }
        role_assign($role, $actor->id, $context->id);
        foreach (["view", "exportreports", "manageusers"] as $permission) {
            $DB->insert_record("koperedashboard_corp_grant", (object)["companyid" => $company, "userid" => $actor->id,
                "permission" => $permission, "status" => 1, "timecreated" => time(), "timemodified" => time()]);
        }
        $this->setUser($actor);
        $service = new report_service();
        $this->assertSame(1, $service->snapshot("members", ["companyid" => $company], [], true)["total"]);
        $DB->set_field("koperedashboard_corp_grant", "status", 0,
            ["companyid" => $company, "userid" => $actor->id, "permission" => "exportreports"]);
        $this->assertSame(1, $service->snapshot("members", ["companyid" => $company], [])["total"]);
        $this->expectException(\moodle_exception::class);
        $service->snapshot("members", ["companyid" => $company], [], true);
    }

    /**
     * Empty certificate selections cannot produce an archive.
     */
    public function test_empty_certificate_archive(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $company = $this->fixture("A", "Alice");
        try {
            (new certificate_archive())->generate(["companyid" => $company]);
            $this->fail("Expected empty archive rejection.");
        } catch (\moodle_exception $exception) {
            $this->assertSame("report_ziplimit", $exception->errorcode);
        }
    }

    /**
     * Oversized report cells must not be silently truncated.
     */
    public function test_oversized_cell_rejected(): void {
        $this->expectException(\moodle_exception::class);
        \koperedashboard_corporate\report\columns::cell(str_repeat("x", 1025));
    }

    /**
     * Only a generated report in this request can be delivered.
     */
    public function test_private_download_path(): void {
        $path = make_request_directory() . "/corporate-report.csv";
        file_put_contents($path, "fixture");
        $this->assertSame(realpath($path),
            \koperedashboard_corporate\export\private_download::validate($path, "corporate-report.csv"));
        $this->expectException(\moodle_exception::class);
        \koperedashboard_corporate\export\private_download::validate($path, "corporate-report.pdf");
    }


    /**
     * A manager may read two companies but export only the company with an export grant.
     */
    public function test_multi_company_export_scope(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $a = $this->fixture("A", "Alice");
        $b = $this->fixture("B", "Bob");
        $actor = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        $context = \context_system::instance();
        foreach ([company_access::VIEW, company_access::EXPORT_REPORTS, company_access::MANAGE_USERS] as $capability) {
            assign_capability($capability, CAP_ALLOW, $role, $context->id);
        }
        role_assign($role, $actor->id, $context->id);
        $manager = new \koperedashboard_corporate\service\manager_service();
        $manager->save($a, (int)$actor->id, ["view", "manageusers", "exportreports"]);
        $manager->save($b, (int)$actor->id, ["view", "manageusers"]);
        $this->setUser($actor);
        $service = new report_service();
        $first = $service->snapshot("members", ["companyid" => $a], ["name"], true);
        $second = $service->snapshot("members", ["companyid" => $b], ["name"]);
        $this->assertSame(1, $first["total"]);
        $this->assertSame(1, $second["total"]);
        $this->assertStringContainsString("Alice", $first["rows"][0]["name"]);
        $this->assertStringContainsString("Bob", $second["rows"][0]["name"]);
        try {
            (new report_exporter())->generate("members", ["companyid" => $b], ["name"], "csv");
            $this->fail("Expected company-specific export access denial.");
        } catch (\moodle_exception $exception) {
            $this->assertSame("accessdenied", $exception->errorcode);
        }
        $this->setAdminUser();
        $manager->save($a, (int)$actor->id, ["view", "manageusers"]);
        $this->setUser($actor);
        $this->assertSame(1, $service->snapshot("members", ["companyid" => $a], ["name"])["total"]);
        $this->assertSame(1, $service->snapshot("members", ["companyid" => $b], ["name"])["total"]);
        $this->assertEquals(0, $DB->get_field("koperedashboard_corp_grant", "status",
            ["companyid" => $a, "userid" => $actor->id, "permission" => "exportreports"], MUST_EXIST));
        $this->expectException(\moodle_exception::class);
        (new report_exporter())->generate("members", ["companyid" => $a], ["name"], "csv");
    }
}
