# Corporate management — stage 01

Internal Kopere Dashboard subplugin, GPL v3 or later. Component: `koperedashboard_corporate`.
Requires Moodle 4.5 LTS and the parent Dashboard build 2026120800 or newer.
Install with the standard Moodle upgrade; no parent version change is required for the new subplugin.
Stage 01 introduced no public AJAX endpoints, write operations, automatic role assignments, payment integration or scheduled jobs. Stage 02 adds company mutations and the native custom field configuration endpoints.

## Data and authorization

- `koperedashboard_corp_company`: organisation metadata, unique internal identifier and optional unique native cohort association.
- `koperedashboard_corp_member`: unique company/user relationship, status and lifecycle timestamps.
- `koperedashboard_corp_grant`: unique company/user/permission relationship, independent of membership. Stage 01 supported only `view`; stage 02 adds `managecompanies`.

Status 1 means active; 0 means inactive. All relationship records reference existing Moodle entities. XMLDB keys describe relationships; service-layer checks remain required because Moodle does not enforce every foreign key across supported databases.

Native system capability `koperedashboard/corporate:view` permits entry. Delegated access additionally requires an active `view` grant and an active company. `manageall` with `view` permits global corporate reads including inactive companies; the normal Moodle site administrator override applies. No Dashboard-wide capability is granted. Revocation and suspension are checked on each access; no authorization cache is used. Unknown operations fail closed. Repositories are internal and must not be exposed as external APIs. Every future operation must check the company and resource, scope SQL by company, and revalidate authorization before mutation.

Membership is not administrative authorization. Cohorts and groups are planned as native projections, not as a security boundary. No academic records are duplicated. Shared courses do not offer independent academic histories per company.

Company contact fields are reserved for institutional contact information in this stage; no input interface exists. Before stage 02 allows personal contact details or sole trader data, extend the Privacy API and define subject linkage, retention and erasure policy. The current privacy provider exports and deletes personal membership/grant records only in the approved system context and never deletes Moodle accounts. Future synchronisation with cohorts and groups must extend those deletion paths.

Use the parent layout and menu; no KPI is registered. The parent global audit search is not company-scoped; do not expose it to managers. Future audit linkage, files, events, services, and transactions will be implemented only in their approved stages. The existing parent layout includes an external logo URL; this subplugin adds no external dependency.

## Validation

Run Moodle PHPUnit for the component and the canonical validator in check mode. Existing CI includes older Moodle branches that are below this subplugin's minimum; do not change the parent or workflows without separate authorization.

## Stage 02
Company CRUD (no hard delete), scoped pagination, raster logos, native custom fields and events are provided. Only global corporate administrators with managecompanies can create or change status. Delegated edits require both capabilities and explicit grants. Contactuserid links personal contact and fiscal data to a Moodle user for privacy export/erasure; name and internal identifier must identify the organisation, and custom fields must not contain personal data. No CNPJ-specific restriction is imposed on international tax identifiers. Company status changes do not alter any Moodle account or enrolment. Custom field configuration is restricted to global administrators; embedded files are disabled. The original parent CI includes unsupported Moodle versions; no workflow change was made.

Delegated administrators cannot change internal identifiers or contact subject linkage. Recent audit history is restricted to global corporate administrators. Historical audit entries contain only field names and company references, not contact values.

## Stage 03 — Manager delegation
Assign corresponding native corporate capabilities through Moodle before granting per-company view, managecompanies or managemanagers. No roles are assigned automatically. Global corporate managers with managemanagers can search eligible site users; delegated managers search only active members or existing grant holders in their company. Only global managers can delegate managemanagers. Self-edit, site administrator targets, global manager targets for delegated actors and targets with higher grants are rejected. Empty selection revokes supported grants, preserving inactive records. The companies lock serializes grant writes and company status changes. Core events use relateduserid; central audit references a grant row, not an additional target user ID. Privacy export and deletion cover active and revoked grants; core log retention and parent audit retention remain separate. No membership or enrolment changes occur.

## Stage 04 — Members and cohorts
The manageusers operation controls company membership. Global corporate managers can associate existing accounts; manual account creation additionally requires moodle/user:create. Delegated managers can only operate on existing company links. No role or account suspension is changed. New accounts use Moodle password recovery, no password is sent. Dedicated invisible cohorts are identified by component and corporate company ID; external cohorts are never adopted. Any native cohort enrolment instance blocks membership changes that would affect the projection. Reconciliation adds missing active members only, reports external additions and missing cohorts, and never removes external additions automatically. Resolve deleted or conflicting cohort references administratively before repair. CSV is UTF-8, comma separated, exact headers username,firstname,lastname,email, maximum 100 rows/256 KiB, preview bound to session, company and actor for 10 minutes, all-or-nothing confirmation; global access only. Invitations target existing accounts, with a 256-bit secret sent by native email, never stored in Moodle message history, digest only in the database, account-bound and single-use for seven days, max 20 per company/hour. Delegated managers cannot invite unrelated accounts. Privacy includes invitation metadata, omits token hashes from exports, removes invitation records when requested; native cohort and account privacy remains governed by core. No automatic cleanup of expired invitations or scheduled reconciliation is introduced; reconciliation is manual. External changes to native enrolment instances cannot be locked by this plugin and must be coordinated administratively.
