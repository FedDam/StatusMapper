# Changelog

All notable changes to this plugin are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the plugin uses
[Semantic Versioning](https://semver.org/).

## [1.1.0] - 2026-12-14

### Added
- REST API endpoint `GET /api/rest/plugins/StatusMapper/statuses`: statuses as the web page shows them
  (label, color, workflow transitions, mapping). Returns 403 to users subject to a mapping.
- REST API responses (issues, lists, history) show the external status to users below the threshold (MantisBT 2.1+).
- Email bodies show the external status to each recipient below the threshold.
- CSV and Excel exports of the issue list show external status names.
- Configuration page: each mapping reads as a sentence, a note when a project mapping overrides an
  "All projects" one, and a preview of what a user of a given level sees on a project.
- Mappings with the same internal and external status are rejected.
- License (GPL-2.0), English README (Italian in `README.it.md`).

### Changed
- A project mapping applies only to that project; for the same internal status it wins over the "All projects" one.
- The status-change email is suppressed only when the status the user sees does not change
  (e.g. between two internal statuses mapped to the same external one); otherwise it is sent with external names.
- Status colors are also replaced through MantisBT 2.x CSS classes (`status-N-fg`, `status-N-bg`).
- Only HTML responses and issue exports are rewritten; downloads, JSON and RSS are left untouched.
- Form fields (`<textarea>`, `<input>`) are never rewritten, so editing a text never saves the external name.
- Labels are replaced in one pass (no chained replacements).
- The script hiding duplicated status options is an external file (`files/status_dedupe.js`):
  MantisBT's Content-Security-Policy blocked the former inline script. It only touches status drop-downs.
- Form actions moved to `pages/config_update.php`; form tokens named `plugin_StatusMapper_*`.
- The configuration page requires `manage_plugin_threshold`.
- Only events declared by the running MantisBT version are hooked (compatibility from 2.0.0).

### Fixed
- Blank page when a regular expression failed on a very large page: the original page is returned.
- Unknown `err` values in the configuration page URL are ignored.

## [1.0.0] - 2026-06-25

### Added
- Per-project mappings from an internal to an external status, with an access-level threshold per mapping.
- Web pages show the external status (name and color), hide internal statuses from status drop-downs and history.
- Status-change emails to users below the threshold are suppressed.
