# Changelog

This changelog documents published GitHub releases using changes verified between consecutive published release tags.

## 3.1.6 - 2026-12-01

- Return cleanly from the dashboard navigation extension when navigation is unavailable in the current page context.
- Updated the release metadata and removed the obsolete code-checker suppression from the exception handler.

**Comparison:** [3.1.5...3.1.6](https://github.com/EduardoKrausME/moodle-local-kopere_dashboard/compare/3.1.5...3.1.6)

## 3.1.5 - 2026-11-24

- Added a security reporting policy with coordinated vulnerability disclosure guidance.
- Updated release metadata; no functional dashboard changes were made in this tag.

**Comparison:** [3.1.4...3.1.5](https://github.com/EduardoKrausME/moodle-local-kopere_dashboard/compare/3.1.4...3.1.5)

## 3.1.4 - 2026-11-06

- Added dark-mode styling for Kopere Dashboard navigation, cards and other interface elements using Moodle's active Bootstrap theme.
- Updated line and donut charts to use theme-derived CSS colors and redraw after theme changes without reloading the page.
- Updated the compiled CSS and dashboard AMD build for the new styling.

**Full comparison:** [3.1.3...3.1.4](https://github.com/EduardoKrausME/moodle-local-kopere_dashboard/compare/3.1.3...3.1.4)

## 3.1.3 - 2026-10-30

- Added accessible helpdesk category descriptions to the ticket creation form and updated them when the selected category changes.
- Included the production AMD module for dynamic category descriptions.

**Full comparison:** [3.1.2...3.1.3](https://github.com/EduardoKrausME/moodle-local-kopere_dashboard/compare/3.1.2...3.1.3)

## 3.1.2 - 2026-10-27

- Added permission-aware Kopere BI summaries to user and course detail pages, including reusable report templates and tests for installations without Kopere BI.
- Fixed URL serialization for user and course autocomplete suggestions.
- Improved contract PDF acceptance-receipt layout and handling of missing notification text.
- Aligned subplugin requirements, localization and Moodle coding-standard checks.

**Full comparison:** [3.1.1...3.1.2](https://github.com/EduardoKrausME/moodle-local-kopere_dashboard/compare/3.1.1...3.1.2)

## 3.1.1 - 2026-10-22

### Added

- Added a security advisory on the Kopere Dashboard home page for site administrators running PHP versions affected by the October 2026 PHP security issues (CVE-2026-109618 and CVE-2026-109619).
- The advisory checks the PHP version serving the web request, identifies the fixed upstream release for supported PHP 8.2–8.5 branches, and distinguishes unsupported older versions. Linux distribution security backports may require separate verification.
- Added a per-administrator option to dismiss the advisory for the currently installed PHP version. The dismissal uses a session-key-protected POST request and administrator permission checks; it does not suppress a notice after the runtime version changes.
- Added a dedicated Mustache notice template, styling, and English and Brazilian Portuguese strings.

### Tests

- Added regression tests for affected and fixed PHP version thresholds, administrator-only visibility, and version-specific dismissal preferences.
- Updated PHPUnit coverage annotations in the security notice tests.

[Compare changes: 3.1.0...3.1.1](https://github.com/EduardoKrausME/moodle-local-kopere_dashboard/compare/3.1.0...3.1.1)

## 3.1.0 - 2026-10-19

### Added

- Added convention-based discovery of compatible external Moodle plugins, in addition to Kopere Dashboard's native `koperedashboard_*` subplugins. External integrations expose a `classes/menu.php` class with a public static `menu::get_definition()` method.
- Extended the plugin management interface to display and manage enabled integrations using their full Moodle component identifiers, including menu ordering and activation state.
- Documented the external integration contract in the README and English/Brazilian Portuguese plugin-creation guides.
- Added tests for native menu contracts and automatic discovery of compatible external plugins.

### Changed

- Isolated native subplugin enumeration from external plugin discovery to avoid recursive Moodle plugin manager initialization.
- Required callable public menu definitions for compatible integrations and skipped disabled external plugins.
- Updated the bundled Dashboard subplugins' dependency requirements to `local_kopere_dashboard` build `2026101900`.

[Compare changes: 3.0.28...3.1.0](https://github.com/EduardoKrausME/moodle-local-kopere_dashboard/compare/3.0.28...3.1.0)
