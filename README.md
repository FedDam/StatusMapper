# StatusMapper

MantisBT plugin that shows some users an **external** status in place of an **internal** one.

Typical use: customers who report issues should see "In progress" while the team moves the issue through
"Internal testing", "Internal review" and so on. Developers keep seeing the real statuses.

To create statuses and pick their colors, see the companion plugin
[CustomStatuses](https://github.com/FedDam/CustomStatuses). The two plugins are independent.

## Requirements

MantisBT 2.0.0 or later. Tested on 2.0.0, 2.28.3 and 2.29.0 (PHP 7.0 to 8.3; the code is PHP 5.6 compatible).

## Installation

1. Copy the `StatusMapper` folder into MantisBT's `plugins/` directory.
2. Install it from *Manage → Manage Plugins*.
3. Open its configuration page (requires `manage_plugin_threshold`, administrator by default).

## Configuration

Each mapping reads as a sentence: *in project X, users up to level Y see status B instead of status A*.

- A mapping for a project applies only to that project; an "All projects" mapping applies everywhere.
  For the same internal status, the project mapping wins.
- Users above the level see the real status.
- The **preview** shows, for a user level and a project, which status each real status is displayed as.

## What it covers

| Where | Behaviour |
|---|---|
| Web pages | Internal status names and colors (MantisBT 2.x CSS classes and legacy `bgcolor`) are replaced; internal statuses are removed from status drop-downs and history rows. Form fields (`<textarea>`, `<input>`) are never changed. |
| CSV / Excel export | Status names are replaced. |
| REST API (2.1+) | Status objects in JSON responses (issues, lists, history) are replaced for the requesting user. |
| Status-change email | Not sent when the status the user sees does not change (e.g. two internal statuses mapped to the same external one). |
| Email body | Internal status names are replaced for each recipient. |
| `GET /api/rest/plugins/StatusMapper/statuses` | Statuses as the web page shows them (label, color, workflow, mapping). Returns 403 to users subject to a mapping. |

Not covered: `GET /api/rest/config?option=status_enum_string` (raw status list), RSS feeds, and Summary/filters,
where two internal statuses mapped to the same external one appear as two identical rows.

## Upgrading from 1.0.0

The database schema is unchanged; existing mappings keep working.

## License

See [LICENSE](LICENSE).
