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
 * Redeem an invitation using a POSTed secret.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use koperedashboard_corporate\service\invite_service;

require_once(__DIR__ . "/../../../../config.php");
require_login();
$context = context_system::instance();
$url = new moodle_url("/local/kopere_dashboard/plugins/corporate/invite_accept.php");
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_title(get_string("acceptinvite", "koperedashboard_corporate"));
if ($submitted = data_submitted()) {
    require_sesskey();
    (new invite_service())->accept(trim(clean_param($submitted->token ?? "", PARAM_ALPHANUM)));
    redirect(new moodle_url("/my/"), get_string("inviteaccepted", "koperedashboard_corporate"));
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template("koperedashboard_corporate/invite_accept", [
    "url" => $url, "sesskey" => sesskey(),
]);
echo $OUTPUT->footer();
