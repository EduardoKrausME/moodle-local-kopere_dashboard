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
 * POST-only authorized report delivery.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\export\certificate_archive;
use koperedashboard_corporate\export\private_download;
use koperedashboard_corporate\export\report_exporter;
use koperedashboard_corporate\report\registry;
use koperedashboard_corporate\report\request;

require_once(__DIR__ . "/../../../../config.php");
require_once($CFG->libdir . "/filelib.php");
require_login();
if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST" || !data_submitted()) {
    throw new moodle_exception("accessdenied", "koperedashboard_corporate");
}
require_sesskey();
$type = required_param("type", PARAM_ALPHA);
$format = required_param("format", PARAM_ALPHA);
$filter = request::filters();
$columns = optional_param_array("columns", [], PARAM_ALPHA);
(new registry())->require_source($filter["companyid"], $type, true);
if ($format === "zip" && $type === "certificates") {
    $path = (new certificate_archive())->generate($filter);
    private_download::send($path, "corporate-certificates.zip");
    exit;
}
$path = (new report_exporter())->generate($type, $filter, $columns, $format);
private_download::send($path, "corporate-report." . report_exporter::FORMATS[$format]);
exit;
