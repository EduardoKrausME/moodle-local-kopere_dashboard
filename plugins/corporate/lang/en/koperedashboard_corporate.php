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

$string['acceptinvite'] = 'Accept invitation';
$string['accessdenied'] = 'You do not have access to this corporate resource.';
$string['accountsuspended'] = 'Account suspended';
$string['activate'] = 'Activate';
$string['active'] = 'Active';
$string['address'] = 'Address';
$string['associatemember'] = 'Associate account';
$string['cap_manageall'] = 'Manage all companies';
$string['cap_manageall_desc'] = 'Allows global corporate administration, including inactive companies.';
$string['cap_managecatalog'] = 'Manage company catalogue';
$string['cap_managecatalog_desc'] = 'Manage authorized course catalogue links without enrolling users.';
$string['cap_manageclasses'] = 'Manage corporate classes';
$string['cap_manageclasses_desc'] = 'Manage classes within authorized companies. Group mutations also require native course group management.';
$string['cap_managecompanies'] = 'Manage companies';
$string['cap_managecompanies_desc'] = 'Create companies with global corporate access or edit explicitly authorized companies.';
$string['cap_managelicenses'] = 'Manage company licences';
$string['cap_managelicenses_desc'] = 'View authorized lots; only global corporate administrators can change commercial terms.';
$string['cap_managemanagers'] = 'Manage company managers';
$string['cap_managemanagers_desc'] = 'Delegate supported corporate permissions within authorized companies.';
$string['cap_manageusers'] = 'Manage company members';
$string['cap_manageusers_desc'] = 'Manage company membership and owned cohort projections within authorized companies.';
$string['cap_view'] = 'Access corporate management';
$string['cap_view_desc'] = 'Allows entry to corporate management. Company grants are also required for delegated access.';
$string['catalog'] = 'Course catalogue';
$string['catalogactivate'] = 'Associate or activate';
$string['catalogdeactivate'] = 'Deactivate link';
$string['catalogedit'] = 'Edit course selection';
$string['cataloglinked'] = 'Linked courses';
$string['catalognocourses'] = 'No visible courses match the filters.';
$string['catalognotice'] = 'Catalogue changes do not enrol or unenrol users or change academic records.';
$string['catalogselectrequired'] = 'Select at least one course.';
$string['catalogunlinked'] = 'Not linked';
$string['city'] = 'City';
$string['classcapacity'] = 'Planned capacity';
$string['classduplicate'] = 'This class code is already used for this company and course.';
$string['classedit'] = 'Edit class';
$string['classes'] = 'Classes';
$string['classgroup_conflict'] = 'Ownership conflict';
$string['classgroup_drift'] = 'Group name changed externally';
$string['classgroup_missing'] = 'Group missing';
$string['classgroup_ok'] = 'Consistent';
$string['classgroupconflict'] = 'The group is missing, conflicting or externally changed. No external group was adopted or overwritten.';
$string['classgrouphelp'] = 'The class can be deactivated without changing the group. Resolve external conflicts administratively before editing or reactivating it. A deleted group is not recreated automatically.';
$string['classgroupstatus'] = 'Group consistency';
$string['classidnumber'] = 'Internal class code';
$string['classname'] = 'Class name';
$string['classnew'] = 'Create class';
$string['classnone'] = 'No classes match the filters.';
$string['classnotice'] = 'Planned capacity is not a licence reservation. A class does not enrol users or change course group mode. Group changes also require native group management permission.';
$string['classrevision'] = 'The class was changed. Reload before saving.';
$string['classtimeend'] = 'End time';
$string['classtimestart'] = 'Start time';
$string['cohortconflict'] = 'The company cohort is missing or conflicts with an existing cohort membership. No external cohort was adopted.';
$string['cohortenrolblocked'] = 'This cohort is connected to a course enrolment instance. Membership changes are blocked to protect academic data.';
$string['cohortextra'] = 'External cohort memberships retained: {$a}';
$string['cohortmissing'] = 'Missing cohort memberships: {$a}';
$string['companies'] = 'Companies';
$string['company'] = 'Company';
$string['confirmimport'] = 'Confirm import';
$string['contacts'] = 'Contacts';
$string['contactuserid'] = 'Personal contact Moodle user ID (optional)';
$string['contactuserid_help'] = 'Only use this for personal contact data linked to an existing user. Otherwise enter institutional data only. Custom fields must not contain personal data.';
$string['corporate:manageall'] = 'Manage all companies';
$string['corporate:managecatalog'] = 'Manage company catalogue';
$string['corporate:manageclasses'] = 'Manage corporate classes';
$string['corporate:managecompanies'] = 'Manage companies';
$string['corporate:managelicenses'] = 'Manage company licences';
$string['corporate:managemanagers'] = 'Manage company managers';
$string['corporate:manageusers'] = 'Manage company members';
$string['corporate:view'] = 'Access corporate management';
$string['country'] = 'Country';
$string['csv_associate'] = 'Associate existing account';
$string['csv_create'] = 'Create account';
$string['csv_error'] = 'Invalid or conflicting account';
$string['csvfile'] = 'CSV file';
$string['csvhint'] = 'UTF-8, comma-separated, exact headers: username,firstname,lastname,email. Maximum 100 rows and 256 KiB. Existing accounts must match username and email; their data is never overwritten.';
$string['csvpreview'] = 'Preview CSV';
$string['customfields'] = 'Company custom fields';
$string['deactivate'] = 'Deactivate';
$string['duplicateaccount'] = 'The username or email already belongs to an account. No account was changed.';
$string['duplicateidnumber'] = 'This identifier is already in use.';
$string['editcompany'] = 'Edit company';
$string['editmanager'] = 'Edit permissions';
$string['email'] = 'Institutional email';
$string['eventcatalogactivated'] = 'Company catalogue link activated';
$string['eventcatalogassociated'] = 'Course associated with company catalogue';
$string['eventcatalogdeactivated'] = 'Company catalogue link deactivated';
$string['eventclasschanged'] = 'Corporate class changed';
$string['eventcompanyactivated'] = 'Company activated';
$string['eventcompanycreated'] = 'Company created';
$string['eventcompanydeactivated'] = 'Company deactivated';
$string['eventcompanyupdated'] = 'Company updated';
$string['eventlicensechanged'] = 'Company licence lot changed';
$string['eventmanagerassigned'] = 'Corporate manager assigned';
$string['eventmanagerrevoked'] = 'Corporate manager revoked';
$string['eventmanagerupdated'] = 'Corporate manager permissions updated';
$string['eventmemberassociated'] = 'Company member associated';
$string['eventmemberdeactivated'] = 'Company membership deactivated';
$string['findmanager'] = 'Find an existing user';
$string['findmember'] = 'Find existing accounts';
$string['foundation'] = 'The corporate management foundation is available. Company administration will be provided in the next development stage.';
$string['globalfield'] = 'Only a global company administrator can change this field.';
$string['history'] = 'Recent company history';
$string['identity'] = 'Identity';
$string['idnumber'] = 'Internal identifier';
$string['importmembers'] = 'Import CSV';
$string['inactive'] = 'Inactive';
$string['invalidallocation'] = 'An invalid allocation was found. Availability cannot be calculated safely.';
$string['invalidclassterms'] = 'Invalid class name, code, description, capacity or dates.';
$string['invalidcontact'] = 'The linked user does not exist.';
$string['invalidcsv'] = 'Invalid CSV file or limits exceeded.';
$string['invalidfield'] = 'Check the submitted company data.';
$string['invalididnumber'] = 'Use 1–100 ASCII letters, digits, dots, underscores or hyphens, starting with a letter or digit.';
$string['invalidinvite'] = 'Invalid, expired, revoked or already used invitation.';
$string['invalidlicenseterms'] = 'Invalid capacity, policy or validity period.';
$string['invalidlogo'] = 'Use a valid JPEG, PNG or WebP image up to 2 MB and 4096 pixels per side.';
$string['inviteaccepted'] = 'Invitation accepted.';
$string['invitebody'] = 'Sign in to your Moodle account and open {$a->url}. Enter this single-use code: {$a->token}. It expires in seven days.';
$string['invitelimit'] = 'Invitation limit reached for this company.';
$string['invitemailfailed'] = 'Invitation email could not be sent.';
$string['invites'] = 'Invitations';
$string['invitestatus0'] = 'Pending';
$string['invitestatus1'] = 'Accepted';
$string['invitestatus2'] = 'Revoked';
$string['invitestatus3'] = 'Expired';
$string['invitesubject'] = 'Corporate training invitation';
$string['invitetoken'] = 'Invitation code';
$string['licenseaction_activated'] = 'Lot activated';
$string['licenseaction_created'] = 'Lot created';
$string['licenseaction_deactivated'] = 'Lot deactivated';
$string['licenseaction_updated'] = 'Terms updated';
$string['licenseafter'] = 'After';
$string['licenseavailable'] = 'Available now';
$string['licensebefore'] = 'Before';
$string['licensecapacity'] = 'Capacity is below the committed or consumed units.';
$string['licenseconflict'] = 'This request was already used for other terms, or the lot was changed. Reload before saving.';
$string['licenseedit'] = 'Edit licence lot';
$string['licensehistory'] = 'Movement history';
$string['licenselot'] = 'Lot';
$string['licensenew'] = 'Add licence lot';
$string['licensenolimit'] = 'No limit';
$string['licensenone'] = 'No visible licence lots found.';
$string['licensepolicylocked'] = 'Reuse policy cannot change after any allocation has been recorded.';
$string['licensequantity'] = 'Capacity';
$string['licensereusable'] = 'Reusable';
$string['licenses'] = 'Licences';
$string['licensetermshint'] = 'Lots are independent. Licence changes do not assign users or change enrolments. The expiry time is exclusive; all changes to commercial terms require global corporate administration.';
$string['licenseunavailable'] = 'Not currently available';
$string['licenseunlimited'] = 'Unlimited';
$string['licenseused'] = 'Committed or consumed';
$string['licensevalidfrom'] = 'Valid from';
$string['licensevaliduntil'] = 'Valid until (exclusive)';
$string['logo'] = 'Company logo';
$string['managerformhint'] = 'Select no permissions to revoke access. The target must already have the corresponding native Moodle capabilities.';
$string['managername'] = 'Manager';
$string['managerpermissions'] = 'Permissions';
$string['managerrequiresview'] = 'Company view permission is required for other permissions.';
$string['managers'] = 'Corporate managers';
$string['managersearchhint'] = 'Enter at least three characters of the first or last name. Only eligible accounts in your scope are shown, up to 30 results.';
$string['members'] = 'Members';
$string['menu_desc'] = 'Manage corporate training within Kopere Dashboard.';
$string['menu_title'] = 'Corporate management';
$string['missingmanagercapability'] = 'The target does not have the required native Moodle capability.';
$string['name'] = 'Company name';
$string['newaccounthint'] = 'A random password is generated and never displayed. The user must use the Moodle password recovery flow to access the account.';
$string['newcompany'] = 'New company';
$string['newmember'] = 'Create member account';
$string['nocompanies'] = 'No companies are available to your account.';
$string['nohistory'] = 'No recorded changes.';
$string['noinvites'] = 'No invitations.';
$string['nomanagers'] = 'No managers assigned.';
$string['nomatchingmanagers'] = 'No eligible users found.';
$string['nomembers'] = 'No members found.';
$string['operationbusy'] = 'Another company operation is in progress. Try again.';
$string['permission_managecatalog'] = 'Manage course catalogue';
$string['permission_manageclasses'] = 'Manage classes';
$string['permission_managecompanies'] = 'Edit company';
$string['permission_managelicenses'] = 'Manage licences';
$string['permission_managemanagers'] = 'Manage company managers';
$string['permission_manageusers'] = 'Manage members';
$string['permission_view'] = 'View company';
$string['phone'] = 'Phone';
$string['pluginname'] = 'Corporate management';
$string['postcode'] = 'Postal code';
$string['previewchanged'] = 'The preview expired, contains errors or no longer matches account data. Generate a new preview.';
$string['privacy:metadata:company'] = 'Company contact data associated with a user.';
$string['privacy:metadata:companyid'] = 'The company associated with the relationship.';
$string['privacy:metadata:contactdata'] = 'Personal contact or tax data if linked to a user.';
$string['privacy:metadata:contactuserid'] = 'Moodle user associated with personal contact data.';
$string['privacy:metadata:customfield'] = 'Native company custom fields for non-personal institutional information.';
$string['privacy:metadata:grant'] = 'Corporate permissions assigned to a user.';
$string['privacy:metadata:invite'] = 'Account-bound company invitations.';
$string['privacy:metadata:member'] = 'Corporate membership relationships of a user.';
$string['privacy:metadata:permission'] = 'The corporate operation authorized for the user.';
$string['privacy:metadata:status'] = 'The relationship status.';
$string['privacy:metadata:timecreated'] = 'The time the relationship was created.';
$string['privacy:metadata:timeended'] = 'The time the membership ended.';
$string['privacy:metadata:timeexpires'] = 'Invitation expiry time.';
$string['privacy:metadata:timemodified'] = 'The last modification time of the relationship.';
$string['privacy:metadata:tokenhash'] = 'One-way hash of the invitation code.';
$string['privacy:metadata:userid'] = 'The Moodle user associated with the relationship.';
$string['reconcile'] = 'Repair missing memberships';
$string['revokeinvite'] = 'Revoke invitation';
$string['sendinvite'] = 'Send invitation';
$string['status'] = 'Status';
$string['statusnotice'] = 'Changing company status preserves accounts and academic records.';
$string['taxid'] = 'Tax identifier';
