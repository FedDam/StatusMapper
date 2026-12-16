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

## Setup guide

Step by step, with the screens of MantisBT 2.29.

### 1. Install the plugin

1. Copy the `StatusMapper` folder into the `plugins/` folder of MantisBT (or unzip the release you downloaded there).
2. Sign in as administrator and open **Manage → Manage Plugins**. Under *Available Plugins* click **Install** in the row of **StatusMapper**.

![Available plugins](docs/images/en/manage_plugins_available.png)

3. The plugin now appears under *Installed Plugins*. Click its name to open its settings.

![Installed plugins](docs/images/en/manage_plugins_installed.png)

### 2. Create the internal statuses (optional)

StatusMapper only *renames* statuses for some users. The internal statuses (for example "In review") can be created with the companion plugin [CustomStatuses](https://github.com/FedDam/CustomStatuses), or be the ones MantisBT already has.

### 3. Open the settings

With no mapping, everybody sees the real statuses.

![Settings with no mappings](docs/images/en/sm_empty.png)

### 4. Add a mapping

Click **New mapping** and answer the three questions:

1. **Which status do you want to change, and into what?** Pick the internal status on the left and the status people must see on the right. The example below the menus shows the result.
2. **Who is it for?** Users up to this access level (for example *reporter*, the customers) see the new status. Users above it always see the real one.
3. **In which projects?** *All projects*, or one project. A project mapping wins over the one for all projects.

![New mapping](docs/images/en/sm_new_mapping.png)

### 5. Check the list

Every mapping reads as a sentence. Use **Edit** to change it or **Delete** to remove it.

![List of mappings](docs/images/en/sm_list.png)

### 6. Try the preview

**Preview** shows, for an access level and a project, how every real status is displayed. Use it before telling anyone.

![Preview](docs/images/en/sm_preview.png)

## Configuration

Each mapping reads as a sentence: *in project X, users up to level Y see status B instead of status A*.

- A mapping for a project applies only to that project; an "All projects" mapping applies everywhere.
  For the same internal status, the project mapping wins.
- Users above the level see the real status.
- The **preview** shows, for a user level and a project, which status each real status is displayed as.

## What it covers

| Where | Behaviour |
|---|---|
| Web pages | Internal status names and colors (MantisBT 2.x CSS classes and legacy `bgcolor`) are replaced; internal statuses are removed from status drop-downs and history rows. Text written by users (summary, description, notes, custom fields) and form fields (`<textarea>`, `<input>`) are never changed. |
| CSV / Excel export | Status names are replaced. |
| REST API (2.1+) | Status objects in JSON responses (issues, lists, history) are replaced for the requesting user. |
| Status-change email | Not sent when the status the user sees does not change (e.g. two internal statuses mapped to the same external one). |
| Email body | Internal status names are replaced for each recipient. |
| `GET /api/rest/plugins/StatusMapper/statuses` | Statuses as the web page shows them (label, color, workflow, mapping). Returns 403 to users subject to a mapping. |

Not covered: `GET /api/rest/config?option=status_enum_string` (raw status list), RSS feeds, and Summary/filters,
where two internal statuses mapped to the same external one appear as two identical rows.

## License

See [LICENSE](LICENSE).
