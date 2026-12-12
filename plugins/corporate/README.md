# Corporate management — stage 01

Internal Kopere Dashboard subplugin, GPL v3 or later. Component: `koperedashboard_corporate`.
Requires Moodle 4.5 LTS and the parent Dashboard build 2026120800 or newer.
Install with the standard Moodle upgrade; no parent version change is required for the new subplugin.
No public AJAX endpoints, write operations, automatic role assignments, payment integration or scheduled jobs are exposed.

## Data and authorization

- `koperedashboard_corp_company`: organisation metadata, unique internal identifier and optional unique native cohort association.
- `koperedashboard_corp_member`: unique company/user relationship, status and lifecycle timestamps.
- `koperedashboard_corp_grant`: unique company/user/permission relationship, independent of membership. Only the operation `view` is supported now.

Status 1 means active; 0 means inactive. All relationship records reference existing Moodle entities. XMLDB keys describe relationships; service-layer checks remain required because Moodle does not enforce every foreign key across supported databases.

Native system capability `koperedashboard/corporate:view` permits entry. Delegated access additionally requires an active `view` grant and an active company. `manageall` with `view` permits global corporate reads including inactive companies; the normal Moodle site administrator override applies. No Dashboard-wide capability is granted. Revocation and suspension are checked on each access; no authorization cache is used. Unknown operations fail closed. Repositories are internal and must not be exposed as external APIs. Every future operation must check the company and resource, scope SQL by company, and revalidate authorization before mutation.

Membership is not administrative authorization. Cohorts and groups are planned as native projections, not as a security boundary. No academic records are duplicated. Shared courses do not offer independent academic histories per company.

Company contact fields are reserved for institutional contact information in this stage; no input interface exists. Before stage 02 allows personal contact details or sole trader data, extend the Privacy API and define subject linkage, retention and erasure policy. The current privacy provider exports and deletes personal membership/grant records only in the approved system context and never deletes Moodle accounts. Future synchronisation with cohorts and groups must extend those deletion paths.

Use the parent layout and menu; no KPI is registered. The parent global audit search is not company-scoped; do not expose it to managers. Future audit linkage, files, events, services, and transactions will be implemented only in their approved stages. The existing parent layout includes an external logo URL; this subplugin adds no external dependency.

## Validation

Run Moodle PHPUnit for the component and the canonical validator in check mode. Existing CI includes older Moodle branches that are below this subplugin's minimum; do not change the parent or workflows without separate authorization.
