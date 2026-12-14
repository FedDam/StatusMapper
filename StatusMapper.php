<?php
/**
 * StatusMapper Plugin for MantisBT
 *
 * Replaces internal status labels with external ones for low-privilege users.
 * The threshold is configured per mapping row: a user sees the external status when
 * their access level on the project is <= the row's threshold.
 *
 * Architecture:
 *   init() starts ob_start() for every request with a session. The buffer callback
 *   (process_buffered_output) fires at PHP shutdown, when DB, config and auth are ready;
 *   it rewrites only HTML responses. Inside the callback the plugin context is restored
 *   with plugin_push_current() so that plugin_table() works.
 *
 * Scope of a mapping: a row with project_id = P applies only to pages of project P
 * (or to "all projects" pages); a row with project_id = 0 applies everywhere. For the
 * same internal status, the project row wins over the "all projects" row.
 *
 * Outside HTML pages:
 *   - REST API: a middleware rewrites the status objects of JSON responses (issues, history).
 *   - Emails: the status-change email is suppressed when the visible status does not change; the body
 *     of every email is rewritten
 *     for its recipient (EVENT_DISPLAY_EMAIL, recipient read from email_store()'s arguments).
 */

class StatusMapperPlugin extends MantisPlugin {

    public function register() {
        $this->name        = plugin_lang_get( 'plugin_name' );
        $this->description = plugin_lang_get( 'plugin_description' );
        $this->version     = '1.1.0';
        $this->requires    = array( 'MantisCore' => '2.0.0' );
        $this->page        = 'config';
        $this->author      = 'Federico D\'Amico';
        $this->contact     = '';
        $this->url         = 'https://github.com/FedDam/StatusMapper';
    }

    public function config() {
        // observer_threshold is no longer used (threshold is now per-mapping row)
        // but kept here so MantisBT doesn't warn about the value still in the DB
        return array(
            'observer_threshold' => REPORTER,
        );
    }

    public function schema() {
        return array(
            // Version 0: initial table (no threshold column)
            array( 'CreateTableSQL', array(
                plugin_table( 'mapping' ),
                "id              I NOTNULL UNSIGNED AUTOINCREMENT PRIMARY,
                 project_id      I NOTNULL DEFAULT '0',
                 internal_status I NOTNULL,
                 external_status I NOTNULL",
                array( 'mysql' => 'DEFAULT CHARSET=utf8' )
            ) ),
            // Version 1: add per-row threshold (default = REPORTER = 25)
            array( 'AddColumnSQL', array(
                plugin_table( 'mapping' ),
                "threshold I NOTNULL DEFAULT '25'"
            ) ),
        );
    }

    public function hooks() {
        $t_hooks = array(
            'EVENT_LAYOUT_PAGE_FOOTER'  => 'page_footer',
            'EVENT_NOTIFY_USER_EXCLUDE' => 'notify_user_exclude',
            'EVENT_REST_API_ROUTES'     => 'rest_routes',
            'EVENT_DISPLAY_EMAIL'       => 'email_text',
        );
        // Older MantisBT versions do not declare every event (e.g. no REST API): hooking an undeclared
        // event raises a warning, so only declared events are hooked.
        global $g_event_cache;
        foreach ( array_keys( $t_hooks ) as $t_event ) {
            if ( is_array( $g_event_cache ) && !isset( $g_event_cache[ $t_event ] ) ) {
                unset( $t_hooks[ $t_event ] );
            }
        }
        return $t_hooks;
    }

    // =========================================================================
    // init()
    // =========================================================================

    public function init() {
        if ( PHP_SESSION_ACTIVE !== session_status() ) {
            return;
        }
        ob_start( array( $this, 'process_buffered_output' ) );
    }

    // =========================================================================
    // Output buffer callback — runs at PHP shutdown
    // =========================================================================

    public function process_buffered_output( $p_output ) {
        // Ticket exports carry the status column: only the labels are replaced there.
        // Anything else that is not an HTML page (downloads, JSON, RSS...) is left untouched.
        $t_is_export = $this->is_ticket_export();
        if ( $p_output === '' || ( !$t_is_export && !$this->is_html_response() ) ) {
            return $p_output;
        }

        plugin_push_current( 'StatusMapper' );
        $t_maps = array( 'labels' => array(), 'colors' => array(), 'classes' => array() );
        if ( function_exists( 'auth_is_user_authenticated' ) && auth_is_user_authenticated() ) {
            $t_maps = $this->build_maps( $this->applicable_mappings(
                auth_get_current_user_id(), $this->current_page_project_id() ) );
        }
        plugin_pop_current();

        $t_label_map = $t_maps['labels'];
        $t_color_map = $t_maps['colors'];
        $t_class_map = $t_maps['classes'];
        if ( empty( $t_label_map ) && empty( $t_color_map ) && empty( $t_class_map ) ) {
            return $p_output;
        }

        if ( $t_is_export ) {
            return empty( $t_label_map ) ? $p_output : strtr( $p_output, $t_label_map );
        }

        $t_html = $p_output;
        if ( !empty( $t_label_map ) ) {
            $t_html = $this->strip_history_rows( $t_html, $t_label_map );
            $t_html = $this->strip_select_options( $t_html, $t_label_map );
            $t_html = $this->replace_labels( $t_html, $t_label_map );
        }
        if ( !empty( $t_color_map ) ) {
            $t_html = $this->replace_colors( $t_html, $t_color_map );
        }
        if ( !empty( $t_class_map ) && $t_html !== null ) {
            $t_classes = preg_replace_callback(
                '~\bstatus-(\d+)-(fg|bg|color)\b~',
                function ( $m ) use ( $t_class_map ) {
                    $t_value = (int) $m[1];
                    return 'status-' . ( isset( $t_class_map[ $t_value ] ) ? $t_class_map[ $t_value ] : $t_value ) . '-' . $m[2];
                },
                $t_html
            );
            if ( $t_classes !== null ) {
                $t_html = $t_classes;
            }
        }

        // A failed regex (e.g. pcre.backtrack_limit on a very large page) returns null:
        // better the original page than a blank one.
        return ( $t_html === null || $t_html === '' ) ? $p_output : $t_html;
    }

    // =========================================================================
    // Mappings
    // =========================================================================

    /**
     * Mapping rows that apply to the user on the given project, one per internal status.
     * $p_project_id = ALL_PROJECTS (0) on pages that are not tied to a project:
     * then each project row is checked against the user's level on its own project.
     *
     * Returns array( internal_status => array( external_status, threshold, project_id ) ).
     */
    private $mappings_cache = array();

    private function applicable_mappings( $p_user_id, $p_project_id ) {
        $t_key = (int) $p_user_id . ':' . (int) $p_project_id;
        if ( !isset( $this->mappings_cache[ $t_key ] ) ) {
            $this->mappings_cache[ $t_key ] = $this->load_applicable_mappings( $p_user_id, $p_project_id );
        }
        return $this->mappings_cache[ $t_key ];
    }

    private function load_applicable_mappings( $p_user_id, $p_project_id ) {
        if ( $p_project_id > 0 ) {
            $t_result = db_query(
                'SELECT project_id, internal_status, external_status, threshold FROM ' . plugin_table( 'mapping' )
                . ' WHERE project_id = 0 OR project_id = ' . db_param() . ' ORDER BY project_id DESC',
                array( (int) $p_project_id )
            );
        } else {
            $t_result = db_query(
                'SELECT project_id, internal_status, external_status, threshold FROM ' . plugin_table( 'mapping' )
                . ' ORDER BY project_id DESC'
            );
        }

        $t_levels  = array();
        $t_applied = array();
        while ( $t_row = db_fetch_array( $t_result ) ) {
            $t_int = (int) $t_row['internal_status'];
            $t_ext = (int) $t_row['external_status'];
            // ORDER BY project_id DESC: the first row for a status is the most specific one.
            if ( isset( $t_applied[ $t_int ] ) || $t_int === $t_ext ) {
                continue;
            }

            $t_row_project = (int) $t_row['project_id'];
            $t_level_project = $t_row_project > 0 ? $t_row_project : (int) $p_project_id;
            if ( !isset( $t_levels[ $t_level_project ] ) ) {
                $t_levels[ $t_level_project ] = $t_level_project > 0
                    ? access_get_project_level( $t_level_project, $p_user_id )
                    : $this->lowest_access_level( $p_user_id );
            }
            if ( $t_levels[ $t_level_project ] > (int) $t_row['threshold'] ) {
                continue;
            }

            $t_applied[ $t_int ] = array(
                'external_status' => $t_ext,
                'threshold'       => (int) $t_row['threshold'],
                'project_id'      => $t_row_project,
            );
        }
        return $t_applied;
    }

    /** Label and color maps (internal → external) for the applicable mappings. */
    private function build_maps( array $p_mappings ) {
        $t_label_map = array();
        $t_color_map = array();
        $t_class_map = array();
        foreach ( $p_mappings as $t_int => $t_mapping ) {
            $t_ext = $t_mapping['external_status'];
            // MantisBT 2.x colors statuses with CSS classes (status-65-fg, status-65-bg, status-65-color)
            $t_class_map[ (int) $t_int ] = (int) $t_ext;
            $t_int_label = get_enum_element( 'status', $t_int );
            $t_ext_label = get_enum_element( 'status', $t_ext );

            // get_enum_element returns "@N@" for unknown values
            if ( strpos( $t_int_label, '@' ) === false && strpos( $t_ext_label, '@' ) === false
                 && $t_int_label !== $t_ext_label ) {
                $t_label_map[ $t_int_label ] = $t_ext_label;
            }

            if ( function_exists( 'get_status_color' ) ) {
                $t_int_color = strtolower( get_status_color( $t_int ) );
                $t_ext_color = strtolower( get_status_color( $t_ext ) );
                if ( $t_int_color !== '' && $t_ext_color !== '' && $t_int_color !== $t_ext_color ) {
                    $t_color_map[ $t_int_color ] = $t_ext_color;
                }
            }
        }
        return array( 'labels' => $t_label_map, 'colors' => $t_color_map, 'classes' => $t_class_map );
    }

    /** Project of the current page: the bug's project on bug pages, otherwise the selected project. */
    private function current_page_project_id() {
        foreach ( array( 'id', 'bug_id' ) as $t_param ) {
            $t_bug_id = isset( $_REQUEST[ $t_param ] ) ? (int) $_REQUEST[ $t_param ] : 0;
            if ( $t_bug_id > 0 && function_exists( 'bug_exists' ) && bug_exists( $t_bug_id ) ) {
                return (int) bug_get_field( $t_bug_id, 'project_id' );
            }
        }
        return (int) helper_get_current_project();
    }

    /** Lowest access level of the user across accessible projects (for "all projects" rows on global pages). */
    private function lowest_access_level( $p_user_id ) {
        $t_min = access_get_global_level( $p_user_id );
        foreach ( user_get_accessible_projects( $p_user_id ) as $t_pid ) {
            $t_level = access_get_project_level( (int) $t_pid, $p_user_id );
            if ( $t_level < $t_min ) {
                $t_min = $t_level;
            }
        }
        return $t_min;
    }

    /** CSV and Excel exports of the ticket list (not attachments, which may also be text/csv). */
    private function is_ticket_export() {
        $t_script = isset( $_SERVER['SCRIPT_NAME'] ) ? basename( $_SERVER['SCRIPT_NAME'] ) : '';
        return in_array( $t_script, array( 'csv_export.php', 'excel_xml_export.php' ), true );
    }

    private function is_html_response() {
        foreach ( headers_list() as $t_header ) {
            if ( stripos( $t_header, 'Content-Type:' ) === 0 ) {
                return stripos( $t_header, 'text/html' ) !== false;
            }
        }
        return true; // PHP default content type is text/html
    }

    // =========================================================================
    // HTML rewriting
    // =========================================================================

    /** Regex alternation of the internal labels, raw and HTML-encoded. */
    private function labels_alternation( array $p_label_map ) {
        $t_quoted = array();
        foreach ( array_keys( $p_label_map ) as $t_label ) {
            $t_enc = htmlspecialchars( $t_label, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            $t_quoted[] = preg_quote( $t_enc, '~' );
            if ( $t_enc !== $t_label ) {
                $t_quoted[] = preg_quote( $t_label, '~' );
            }
        }
        return implode( '|', array_unique( $t_quoted ) );
    }

    /**
     * Removes entire history <tr> rows whose change column contains an internal label.
     * History rows: 3 cells (date, user, field-name) + 1 plain-text change cell ("old =&gt; new").
     */
    private function strip_history_rows( $p_html, array $p_label_map ) {
        $t_result = preg_replace(
            '~<tr>(?:\s*<td[^>]*>.*?</td>){3}\s*<td[^>]*>[^<]*(?:' . $this->labels_alternation( $p_label_map )
            . ')[^<]*</td>\s*</tr>~si',
            '',
            $p_html
        );
        return $t_result === null ? $p_html : $t_result;
    }

    private function strip_select_options( $p_html, array $p_label_map ) {
        $t_result = preg_replace(
            '~<option[^>]*>\s*(?:' . $this->labels_alternation( $p_label_map ) . ')\s*</option>~i',
            '',
            $p_html
        );
        return $t_result === null ? $p_html : $t_result;
    }

    private function replace_colors( $p_html, array $p_color_map ) {
        foreach ( $p_color_map as $t_from => $t_to ) {
            $t_from_esc = preg_quote( $t_from, '~' );
            $t_html = preg_replace(
                array(
                    // bgcolor="..." attribute (MantisBT bug-list rows)
                    '~(bgcolor\s*=\s*["\'])' . $t_from_esc . '(["\'])~i',
                    // background-color: or background: in inline style attributes
                    '~(background(?:-color)?\s*:\s*)' . $t_from_esc . '([\s;"\'])~i',
                ),
                '${1}' . $t_to . '${2}',
                $p_html
            );
            if ( $t_html !== null ) {
                $p_html = $t_html;
            }
        }
        return $p_html;
    }

    /**
     * Replaces internal labels with external ones in one pass (strtr: longest match first,
     * no chained replacements). Form fields (<textarea>, <input>) are left untouched, so that
     * editing a description or a note never saves the external label in place of the text.
     */
    private function replace_labels( $p_html, array $p_label_map ) {
        $t_pairs = array();
        foreach ( $p_label_map as $t_int => $t_ext ) {
            $t_pairs[ $t_int ] = $t_ext;
            $t_int_html = htmlspecialchars( $t_int, ENT_QUOTES, 'UTF-8' );
            if ( $t_int_html !== $t_int ) {
                $t_pairs[ $t_int_html ] = htmlspecialchars( $t_ext, ENT_QUOTES, 'UTF-8' );
            }
        }

        $t_parts = preg_split( '~(<textarea\b.*?</textarea>|<input\b[^>]*>)~si', $p_html, -1, PREG_SPLIT_DELIM_CAPTURE );
        if ( $t_parts === false ) {
            return strtr( $p_html, $t_pairs );
        }
        foreach ( $t_parts as $t_i => $t_part ) {
            // With DELIM_CAPTURE the captured form fields are at odd indexes.
            if ( $t_i % 2 === 0 ) {
                $t_parts[ $t_i ] = strtr( $t_part, $t_pairs );
            }
        }
        return implode( '', $t_parts );
    }

    // =========================================================================
    // Hooks
    // =========================================================================

    /**
     * Status-change email: MantisBT calls this for every potential recipient; return true to exclude the user.
     * The email is suppressed when the status the user sees does not change, i.e. when old and new status
     * show the same name to them once mapped: internal → its external status, external → itself
     * (e.g. TEST IN CORSO INTERNO → COMPLETATO INTERNO, both shown as IN LAVORAZIONE, or
     * IN LAVORAZIONE → TEST IN CORSO INTERNO). When the visible status changes, the email is sent and its
     * body is rewritten by email_text().
     *
     * The notify type of a status change is the status name with spaces as underscores, but which name
     * (enum name of the bug's project, global enum name, translated label) depends on the MantisBT version
     * and configuration: all of them are accepted, case-insensitive. Other notifications are not affected.
     */
    public function notify_user_exclude( $p_event, $p_bug_id, $p_notify_type, $p_user_id ) {
        if ( !bug_exists( $p_bug_id ) ) {
            return false;
        }
        $t_status     = (int) bug_get_field( $p_bug_id, 'status' );
        $t_project_id = (int) bug_get_field( $p_bug_id, 'project_id' );
        if ( !in_array( strtolower( (string) $p_notify_type ), $this->status_notify_types( $t_status, $t_project_id ), true ) ) {
            return false;
        }
        $t_old_status = $this->previous_status( $p_bug_id, $t_status );
        if ( $t_old_status === null ) {
            return false;
        }

        plugin_push_current( 'StatusMapper' );
        $t_mappings = $this->applicable_mappings( $p_user_id, $t_project_id );
        plugin_pop_current();

        return $this->visible_status( $t_old_status, $t_mappings, $t_project_id )
            === $this->visible_status( $t_status, $t_mappings, $t_project_id );
    }

    /** Status before the last status change of the bug (history is written before the email is sent). */
    private function previous_status( $p_bug_id, $p_current_status ) {
        $t_result = db_query(
            'SELECT old_value, new_value FROM ' . db_get_table( 'bug_history' )
            . ' WHERE bug_id = ' . db_param() . ' AND field_name = ' . db_param() . ' AND type = ' . db_param()
            . ' ORDER BY id DESC',
            array( (int) $p_bug_id, 'status', NORMAL_TYPE ), 1
        );
        $t_row = db_fetch_array( $t_result );
        if ( !$t_row || (int) $t_row['new_value'] !== (int) $p_current_status ) {
            return null;
        }
        return (int) $t_row['old_value'];
    }

    /** Name of the status as the user sees it: the external status name if mapped, else its own. */
    private function visible_status( $p_status, array $p_mappings, $p_project_id ) {
        $t_status = isset( $p_mappings[ $p_status ] ) ? $p_mappings[ $p_status ]['external_status'] : $p_status;
        return strtolower( get_enum_element( 'status', $t_status, null, $p_project_id ) );
    }

    /** Possible notify types for a status: every known name of it, lowercased, spaces as underscores. */
    private function status_notify_types( $p_status, $p_project_id ) {
        $t_names = array(
            MantisEnum::getLabel( config_get( 'status_enum_string', null, null, $p_project_id ), $p_status ),
            MantisEnum::getLabel( config_get( 'status_enum_string', null, null, ALL_PROJECTS ), $p_status ),
            get_enum_element( 'status', $p_status ),
        );
        $t_types = array();
        foreach ( $t_names as $t_name ) {
            if ( $t_name !== '' && strpos( $t_name, '@' ) === false ) {
                $t_types[] = strtolower( str_replace( ' ', '_', $t_name ) );
            }
        }
        return array_values( array_unique( $t_types ) );
    }

    /**
     * Rewrites the body of a notification email for its recipient. EVENT_DISPLAY_EMAIL carries only the
     * text: the recipient and the bug come from the arguments of email_store() and of
     * email_bug_info_to_one_user() on the call stack. If they are not there (other uses of the event,
     * e.g. email_send() at delivery time) the text is returned unchanged.
     */
    public function email_text( $p_event, $p_string ) {
        $t_recipient = null;
        $t_bug_id    = null;
        foreach ( debug_backtrace( 0, 12 ) as $t_frame ) {
            if ( !isset( $t_frame['function'], $t_frame['args'] ) ) {
                continue;
            }
            if ( $t_frame['function'] === 'email_store' && isset( $t_frame['args'][0] ) ) {
                $t_recipient = $t_frame['args'][0];
            } else if ( $t_frame['function'] === 'email_bug_info_to_one_user' && isset( $t_frame['args'][0]['email_bug'] ) ) {
                $t_bug_id = (int) $t_frame['args'][0]['email_bug'];
            }
        }
        if ( $t_recipient === null || $t_bug_id === null || !bug_exists( $t_bug_id ) ) {
            return $p_string;
        }
        $t_user_id = user_get_id_by_email( $t_recipient );
        if ( !$t_user_id ) {
            return $p_string;
        }

        plugin_push_current( 'StatusMapper' );
        $t_mappings = $this->applicable_mappings( $t_user_id, (int) bug_get_field( $t_bug_id, 'project_id' ) );
        plugin_pop_current();
        if ( empty( $t_mappings ) ) {
            return $p_string;
        }
        $t_labels = $this->build_maps( $t_mappings )['labels'];
        return empty( $t_labels ) ? $p_string : strtr( $p_string, $t_labels );
    }

    /**
     * REST middleware: in JSON responses replaces each internal status object
     * ({"status": {"id", "name", "label", "color"}} and status history values) with the external one,
     * for the user making the request and the project of the issue that contains it.
     */
    public function rest_middleware( $p_request, $p_response, $p_next ) {
        $t_response = $p_next( $p_request, $p_response );
        if ( !auth_is_user_authenticated()
             || stripos( $t_response->getHeaderLine( 'Content-Type' ), 'application/json' ) === false ) {
            return $t_response;
        }
        $t_body = (string) $t_response->getBody();
        $t_data = json_decode( $t_body, true );
        if ( !is_array( $t_data ) ) {
            return $t_response;
        }

        $t_changed = false;
        $t_data = $this->rewrite_statuses( $t_data, auth_get_current_user_id(), ALL_PROJECTS, $t_changed );
        if ( !$t_changed ) {
            return $t_response;
        }
        $t_new_body = new \Slim\Http\Body( fopen( 'php://temp', 'r+' ) );
        $t_new_body->write( json_encode( $t_data ) );
        return $t_response->withBody( $t_new_body )->withoutHeader( 'Content-Length' );
    }

    /** Walks a decoded JSON tree; the project of the closest issue decides which mappings apply. */
    private function rewrite_statuses( array $p_node, $p_user_id, $p_project_id, &$p_changed ) {
        if ( isset( $p_node['project']['id'] ) && isset( $p_node['status'] ) ) {
            $p_project_id = (int) $p_node['project']['id']; // an issue
        }
        $t_is_status_change = isset( $p_node['field']['name'] ) && $p_node['field']['name'] === 'status';

        foreach ( $p_node as $t_key => $t_value ) {
            if ( !is_array( $t_value ) ) {
                continue;
            }
            $t_is_status = $t_key === 'status'
                || ( $t_is_status_change && ( $t_key === 'old_value' || $t_key === 'new_value' ) );
            if ( $t_is_status && isset( $t_value['id'] ) && !is_array( $t_value['id'] ) ) {
                $p_node[ $t_key ] = $this->external_status( $t_value, $p_user_id, $p_project_id, $p_changed );
            } else {
                $p_node[ $t_key ] = $this->rewrite_statuses( $t_value, $p_user_id, $p_project_id, $p_changed );
            }
        }
        return $p_node;
    }

    private function external_status( array $p_status, $p_user_id, $p_project_id, &$p_changed ) {
        plugin_push_current( 'StatusMapper' );
        $t_mappings = $this->applicable_mappings( $p_user_id, $p_project_id );
        plugin_pop_current();
        $t_int = (int) $p_status['id'];
        if ( !isset( $t_mappings[ $t_int ] ) ) {
            return $p_status;
        }
        $t_ext = $t_mappings[ $t_int ]['external_status'];
        $t_enum = config_get( 'status_enum_string', null, null, $p_project_id );
        $p_changed = true;
        $t_status = $p_status;
        $t_status['id'] = $t_ext;
        if ( isset( $p_status['name'] ) ) {
            $t_status['name'] = MantisEnum::getLabel( $t_enum, $t_ext );
        }
        if ( isset( $p_status['label'] ) ) {
            $t_status['label'] = get_enum_element( 'status', $t_ext );
        }
        if ( isset( $p_status['color'] ) ) {
            $t_status['color'] = get_status_color( $t_ext, null, $p_project_id );
        }
        return $t_status;
    }

    /**
     * After the status mapping, hides duplicated entries in status drop-downs only.
     * External file: MantisBT's Content-Security-Policy (script-src 'self') blocks inline scripts.
     */
    public function page_footer( $p_event ) {
        echo '<script src="' . string_attribute( plugin_file( 'status_dedupe.js' ) ) . '"></script>' . "\n";
    }

    // =========================================================================
    // REST API: GET /api/rest/plugins/StatusMapper/statuses[?project_id=N&lang=italian]
    // =========================================================================

    /**
     * The output buffer rewrites only HTML pages: the REST API sees raw statuses.
     * This endpoint returns statuses as the web page shows them, for API clients.
     */
    public function rest_routes( $p_event_name, $p_event_args ) {
        if ( !function_exists( 'plugin_route_group' ) ) {
            return;
        }
        $t_app    = $p_event_args['app'];
        $t_plugin = $this;
        $t_app->add( array( $t_plugin, 'rest_middleware' ) );
        $t_app->group(
            plugin_route_group(),
            function() use ( $t_app, $t_plugin ) {
                $t_app->get( '/statuses', array( $t_plugin, 'route_statuses' ) );
            }
        );
    }

    /**
     * For each status: id, internal name, label (as on the web page, in the user's language or in
     * ?lang=), color, statuses reachable through the workflow, and the plugin mapping.
     * Reserved to users who see internal statuses on that project: a user subject to a mapping
     * would otherwise learn the internal statuses the plugin hides from them (403).
     */
    public function route_statuses( $p_request, $p_response, $p_args ) {
        $t_project_id = (int) $p_request->getParam( 'project_id', ALL_PROJECTS );
        if ( $t_project_id !== ALL_PROJECTS && !project_exists( $t_project_id ) ) {
            return $p_response->withStatus( HTTP_STATUS_NOT_FOUND, 'Project not found' );
        }
        $t_user_id = auth_get_current_user_id();
        if ( $t_project_id !== ALL_PROJECTS && !access_has_project_level( VIEWER, $t_project_id, $t_user_id ) ) {
            return $p_response->withStatus( HTTP_STATUS_FORBIDDEN, 'Access denied to project' );
        }

        plugin_push_current( 'StatusMapper' );
        $t_own_mappings = $this->applicable_mappings( $t_user_id, $t_project_id );
        $t_all_mappings = $this->project_mappings( $t_project_id );
        plugin_pop_current();
        if ( !empty( $t_own_mappings ) ) {
            return $p_response->withStatus( HTTP_STATUS_FORBIDDEN, 'Internal statuses are not visible to this user' );
        }

        $t_lang     = $p_request->getParam( 'lang', user_pref_get_language( $t_user_id, $t_project_id ) );
        $t_enum     = config_get( 'status_enum_string', null, null, $t_project_id );
        $t_workflow = config_get( 'status_enum_workflow', array(), null, $t_project_id );
        $t_labels   = lang_get( 'status_enum_string', $t_lang );

        $t_statuses = array();
        foreach ( MantisEnum::getValues( $t_enum ) as $t_id ) {
            $t_transitions = isset( $t_workflow[ $t_id ] ) ? MantisEnum::getValues( $t_workflow[ $t_id ] ) : array();
            $t_statuses[] = array(
                'id'          => (int) $t_id,
                'name'        => MantisEnum::getLabel( $t_enum, $t_id ),
                'label'       => MantisEnum::getLocalizedLabel( $t_enum, $t_labels, $t_id ),
                'color'       => get_status_color( $t_id, null, $t_project_id ),
                'transitions' => array_map( 'intval', $t_transitions ),
                'mapping'     => isset( $t_all_mappings[ $t_id ] ) ? $t_all_mappings[ $t_id ] : null,
            );
        }

        return $p_response->withStatus( HTTP_STATUS_SUCCESS )->withJson( array(
            'project_id' => $t_project_id,
            'lang'       => $t_lang,
            'statuses'   => $t_statuses,
        ) );
    }

    /** All mapping rows valid for a project (project row wins over "all projects"), regardless of the user. */
    private function project_mappings( $p_project_id ) {
        $t_result = db_query(
            'SELECT project_id, internal_status, external_status, threshold FROM ' . plugin_table( 'mapping' )
            . ' WHERE project_id = 0 OR project_id = ' . db_param() . ' ORDER BY project_id DESC',
            array( (int) $p_project_id )
        );
        $t_map = array();
        while ( $t_row = db_fetch_array( $t_result ) ) {
            $t_int = (int) $t_row['internal_status'];
            if ( !isset( $t_map[ $t_int ] ) ) {
                $t_map[ $t_int ] = array(
                    'external_status' => (int) $t_row['external_status'],
                    'threshold'       => (int) $t_row['threshold'],
                    'project_id'      => (int) $t_row['project_id'],
                );
            }
        }
        return $t_map;
    }
}
