# Changelog

All notable changes to this plugin are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the plugin uses
[Semantic Versioning](https://semver.org/).

## [1.0.0] - 2026-12-14

First public release.

### Added
- Per-project mappings from an internal to an external status, with an access-level threshold per mapping.
  A project mapping applies only to that project; for the same internal status it wins over the "All projects" one.
- Web pages show the external status (name and color, also through MantisBT 2.x CSS classes), hide internal
  statuses from status drop-downs and history. Only HTML responses and issue exports are rewritten; downloads,
  JSON and RSS are left untouched. Text written by users (summary, description, notes, custom fields, page title,
  history of other fields) and form fields are never rewritten; in CSV and Excel exports only whole status cells are.
- REST API endpoint `GET /api/rest/plugins/StatusMapper/statuses`: statuses as the web page shows them
  (label, color, workflow transitions, mapping). Returns 403 to users subject to a mapping.
- REST API responses (issues, lists, history) show the external status to users below the threshold (MantisBT 2.1+).
- Email bodies show the external status to each recipient below the threshold. The status-change email is
  suppressed only when the status the user sees does not change.
- CSV and Excel exports of the issue list show external status names.
- Configuration page (requires `manage_plugin_threshold`): each mapping reads as a sentence, a note when a project
  mapping overrides an "All projects" one, and a preview of what a user of a given level sees on a project.
  Mappings with the same internal and external status are rejected.
- Compatible with MantisBT 2.0.0 and later: only events declared by the running version are hooked.
- License (GPL-2.0), English README (Italian in `README.it.md`).
