<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Corporate management language strings.
 *
 * @package    koperedashboard_corporate
 * @copyright  2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

$string['accessdenied'] = 'You do not have access to this corporate resource.';
$string['activate'] = 'Activate';
$string['active'] = 'Active';
$string['address'] = 'Address';
$string['cap_manageall'] = 'Manage all companies';
$string['cap_manageall_desc'] = 'Allows global corporate administration, including inactive companies.';
$string['cap_managecompanies'] = 'Manage companies';
$string['cap_managecompanies_desc'] = 'Create companies with global corporate access or edit explicitly authorized companies.';
$string['cap_managemanagers'] = 'Manage company managers';
$string['cap_managemanagers_desc'] = 'Delegate supported corporate permissions within authorized companies.';
$string['cap_view'] = 'Access corporate management';
$string['cap_view_desc'] = 'Allows entry to corporate management. Company grants are also required for delegated access.';
$string['city'] = 'City';
$string['companies'] = 'Companies';
$string['company'] = 'Company';
$string['contacts'] = 'Contacts';
$string['contactuserid'] = 'Personal contact Moodle user ID (optional)';
$string['contactuserid_help'] = 'Only use this for personal contact data linked to an existing user. Otherwise enter institutional data only. Custom fields must not contain personal data.';
$string['corporate:manageall'] = 'Manage all companies';
$string['corporate:managecompanies'] = 'Manage companies';
$string['corporate:managemanagers'] = 'Manage company managers';
$string['corporate:view'] = 'Access corporate management';
$string['country'] = 'Country';
$string['customfields'] = 'Company custom fields';
$string['deactivate'] = 'Deactivate';
$string['duplicateidnumber'] = 'This identifier is already in use.';
$string['editcompany'] = 'Edit company';
$string['editmanager'] = 'Edit permissions';
$string['email'] = 'Institutional email';
$string['eventcompanyactivated'] = 'Company activated';
$string['eventcompanycreated'] = 'Company created';
$string['eventcompanydeactivated'] = 'Company deactivated';
$string['eventcompanyupdated'] = 'Company updated';
$string['eventmanagerassigned'] = 'Corporate manager assigned';
$string['eventmanagerrevoked'] = 'Corporate manager revoked';
$string['eventmanagerupdated'] = 'Corporate manager permissions updated';
$string['findmanager'] = 'Find an existing user';
$string['foundation'] = 'The corporate management foundation is available. Company administration will be provided in the next development stage.';
$string['globalfield'] = 'Only a global company administrator can change this field.';
$string['history'] = 'Recent company history';
$string['identity'] = 'Identity';
$string['idnumber'] = 'Internal identifier';
$string['inactive'] = 'Inactive';
$string['invalidcontact'] = 'The linked user does not exist.';
$string['invalidfield'] = 'Check the submitted company data.';
$string['invalididnumber'] = 'Use 1–100 ASCII letters, digits, dots, underscores or hyphens, starting with a letter or digit.';
$string['invalidlogo'] = 'Use a valid JPEG, PNG or WebP image up to 2 MB and 4096 pixels per side.';
$string['logo'] = 'Company logo';
$string['managerformhint'] = 'Select no permissions to revoke access. The target must already have the corresponding native Moodle capabilities.';
$string['managername'] = 'Manager';
$string['managerpermissions'] = 'Permissions';
$string['managerrequiresview'] = 'Company view permission is required for other permissions.';
$string['managers'] = 'Corporate managers';
$string['managersearchhint'] = 'Enter at least three characters of the first or last name. Only eligible accounts in your scope are shown, up to 30 results.';
$string['menu_desc'] = 'Manage corporate training within Kopere Dashboard.';
$string['menu_title'] = 'Corporate management';
$string['missingmanagercapability'] = 'The target does not have the required native Moodle capability.';
$string['name'] = 'Company name';
$string['newcompany'] = 'New company';
$string['nocompanies'] = 'No companies are available to your account.';
$string['nohistory'] = 'No recorded changes.';
$string['nomanagers'] = 'No managers assigned.';
$string['nomatchingmanagers'] = 'No eligible users found.';
$string['operationbusy'] = 'Another company operation is in progress. Try again.';
$string['permission_managecompanies'] = 'Edit company';
$string['permission_managemanagers'] = 'Manage company managers';
$string['permission_view'] = 'View company';
$string['phone'] = 'Phone';
$string['pluginname'] = 'Corporate management';
$string['postcode'] = 'Postal code';
$string['privacy:metadata:company'] = 'Company contact data associated with a user.';
$string['privacy:metadata:companyid'] = 'The company associated with the relationship.';
$string['privacy:metadata:contactdata'] = 'Personal contact or tax data if linked to a user.';
$string['privacy:metadata:contactuserid'] = 'Moodle user associated with personal contact data.';
$string['privacy:metadata:customfield'] = 'Native company custom fields for non-personal institutional information.';
$string['privacy:metadata:grant'] = 'Corporate permissions assigned to a user.';
$string['privacy:metadata:member'] = 'Corporate membership relationships of a user.';
$string['privacy:metadata:permission'] = 'The corporate operation authorized for the user.';
$string['privacy:metadata:status'] = 'The relationship status.';
$string['privacy:metadata:timecreated'] = 'The time the relationship was created.';
$string['privacy:metadata:timeended'] = 'The time the membership ended.';
$string['privacy:metadata:timemodified'] = 'The last modification time of the relationship.';
$string['privacy:metadata:userid'] = 'The Moodle user associated with the relationship.';
$string['status'] = 'Status';
$string['statusnotice'] = 'Changing company status preserves accounts and academic records.';
$string['taxid'] = 'Tax identifier';
