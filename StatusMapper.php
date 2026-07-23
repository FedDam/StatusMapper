<?php
/**
 * StatusMapper Plugin for MantisBT
 *
 * Replaces internal status labels with external ones for low-privilege users.
 * The threshold is configured per mapping row, not globally.
 *
 * Architecture:
 *   init() starts ob_start() unconditionally (for every HTTP request with a session).
 *   The buffer callback (process_buffered_output) fires at PHP shutdown, by which
 *   time the DB connection, config cache, and auth system are fully operational.
 *   Inside the callback we restore the plugin context via plugin_push_current()
 *   so that plugin_config_get() and plugin_table() work correctly.
 */

class StatusMapperPlugin extends MantisPlugin {

    public function register() {
        $this->name        = plugin_lang_get( 'plugin_name' );
        $this->description = plugin_lang_get( 'plugin_description' );
        $this->version     = '1.0.0';
        $this->requires    = array( 'MantisCore' => '2.0.0' );
        $this->page        = 'config';
        $this->author      = 'Federico D\'Amico';
        $this->contact     = '';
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
        return array(
            'EVENT_LAYOUT_PAGE_FOOTER'  => 'page_footer',
            'EVENT_NOTIFY_USER_EXCLUDE' => 'notify_user_exclude',
        );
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
        plugin_push_current( 'StatusMapper' );

        $t_label_map = array();
        $t_color_map = array();
        if ( function_exists( 'auth_is_user_authenticated' ) && auth_is_user_authenticated() ) {
            $t_maps      = $this->build_maps_for_observer( auth_get_current_user_id() );
            $t_label_map = $t_maps['labels'];
            $t_color_map = $t_maps['colors'];
        }

        plugin_pop_current();

        if ( empty( $t_label_map ) && empty( $t_color_map ) ) {
            return $p_output;
        }

        if ( ! empty( $t_label_map ) ) {
            $p_output = $this->strip_history_rows( $p_output, $t_label_map );
            $p_output = $this->strip_select_options( $p_output, $t_label_map );
            $p_output = $this->replace_labels( $p_output, $t_label_map );
        }

        if ( ! empty( $t_color_map ) ) {
            $p_output = $this->replace_colors( $p_output, $t_color_map );
        }

        return $p_output;
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * Returns label and color maps for which the current user qualifies as observer
     * (access level <= mapping's threshold).
     *
     * Returns array( 'labels' => [...], 'colors' => [...] ).
     */
    private function build_maps_for_observer( $p_user_id ) {
        $t_result = db_query(
            'SELECT project_id, internal_status, external_status, threshold'
            . ' FROM ' . plugin_table( 'mapping' )
        );

        $t_eff_level = null; // lazy-computed for project_id=0 mappings
        $t_label_map = array();
        $t_color_map = array();

        while ( $t_row = db_fetch_array( $t_result ) ) {
            $t_project_id = (int) $t_row['project_id'];
            $t_threshold  = (int) $t_row['threshold'];

            if ( $t_project_id > 0 ) {
                $t_level = access_get_project_level( $t_project_id, $p_user_id );
            } else {
                if ( $t_eff_level === null ) {
                    $t_eff_level = $this->effective_access_level( $p_user_id );
                }
                $t_level = $t_eff_level;
            }

            if ( $t_level > $t_threshold ) {
                continue;
            }

            $t_int = (int) $t_row['internal_status'];
            $t_ext = (int) $t_row['external_status'];
            if ( $t_int === $t_ext ) {
                continue;
            }

            $t_int_label = get_enum_element( 'status', $t_int );
            $t_ext_label = get_enum_element( 'status', $t_ext );

            if ( strpos( $t_int_label, '@' ) !== false
                 || strpos( $t_ext_label, '@' ) !== false ) {
                continue;
            }

            if ( $t_int_label !== $t_ext_label ) {
                $t_label_map[ $t_int_label ] = $t_ext_label;
            }

            if ( function_exists( 'get_status_color' ) ) {
                $t_int_color = strtolower( get_status_color( $t_int ) );
                $t_ext_color = strtolower( get_status_color( $t_ext ) );
                if ( $t_int_color !== $t_ext_color
                     && $t_int_color !== ''
                     && $t_ext_color !== '' ) {
                    $t_color_map[ $t_int_color ] = $t_ext_color;
                }
            }
        }

        return array( 'labels' => $t_label_map, 'colors' => $t_color_map );
    }

    /**
     * Returns the effective access level for the current page context.
     * For project-specific pages uses that project; otherwise uses the
     * minimum level across all accessible projects.
     */
    private function effective_access_level( $p_user_id ) {
        $t_project_id = (int) helper_get_current_project();

        $t_bug_id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;
        if ( $t_bug_id > 0
             && function_exists( 'bug_exists' )
             && bug_exists( $t_bug_id ) ) {
            $t_project_id = (int) bug_get_field( $t_bug_id, 'project_id' );
        }

        if ( $t_project_id > 0 ) {
            return access_get_project_level( $t_project_id, $p_user_id );
        }

        $t_min = access_get_global_level( $p_user_id );
        foreach ( user_get_accessible_projects( $p_user_id ) as $t_pid ) {
            $t_level = access_get_project_level( (int) $t_pid, $p_user_id );
            if ( $t_level < $t_min ) {
                $t_min = $t_level;
            }
        }
        return $t_min;
    }

    /**
     * Removes entire history <tr> rows whose change column contains an internal label.
     * The change column (4th td) is plain text rendered as "old =&gt; new".
     */
    private function strip_history_rows( $p_html, array $p_label_map ) {
        $t_quoted = array();
        foreach ( array_keys( $p_label_map ) as $t_label ) {
            $t_enc = htmlspecialchars( $t_label, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            $t_quoted[] = preg_quote( $t_enc, '~' );
            if ( $t_enc !== $t_label ) {
                $t_quoted[] = preg_quote( $t_label, '~' );
            }
        }
        $t_alt = implode( '|', array_unique( $t_quoted ) );

        // History rows: 3 cells (date, user, field-name) + 1 plain-text change cell.
        // The first 3 may contain nested HTML (e.g. <a> for the user link).
        return preg_replace(
            '~<tr>(?:\s*<td[^>]*>.*?</td>){3}\s*<td[^>]*>[^<]*(?:' . $t_alt . ')[^<]*</td>\s*</tr>~si',
            '',
            $p_html
        );
    }

    private function strip_select_options( $p_html, array $p_label_map ) {
        $t_quoted = array();
        foreach ( array_keys( $p_label_map ) as $t_label ) {
            $t_enc = htmlspecialchars( $t_label, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            $t_quoted[] = preg_quote( $t_enc, '~' );
            if ( $t_enc !== $t_label ) {
                $t_quoted[] = preg_quote( $t_label, '~' );
            }
        }
        $t_alt = implode( '|', array_unique( $t_quoted ) );

        return preg_replace(
            '~<option[^>]*>\s*(?:' . $t_alt . ')\s*</option>~i',
            '',
            $p_html
        );
    }

    private function replace_colors( $p_html, array $p_color_map ) {
        foreach ( $p_color_map as $t_from => $t_to ) {
            $t_from_esc = preg_quote( $t_from, '~' );

            // bgcolor="..." attribute (MantisBT bug-list rows)
            $p_html = preg_replace(
                '~(bgcolor\s*=\s*["\'])' . $t_from_esc . '(["\'])~i',
                '${1}' . $t_to . '${2}',
                $p_html
            );

            // background-color: or background: in inline style attributes
            $p_html = preg_replace(
                '~(background(?:-color)?\s*:\s*)' . $t_from_esc . '([\s;"\'])~i',
                '${1}' . $t_to . '${2}',
                $p_html
            );
        }
        return $p_html;
    }

    private function replace_labels( $p_html, array $p_label_map ) {
        $t_search  = array();
        $t_replace = array();

        foreach ( $p_label_map as $t_int => $t_ext ) {
            $t_int_html = htmlspecialchars( $t_int, ENT_QUOTES, 'UTF-8' );
            $t_ext_html = htmlspecialchars( $t_ext, ENT_QUOTES, 'UTF-8' );

            if ( $t_int !== $t_int_html ) {
                $t_search[]  = $t_int_html;
                $t_replace[] = $t_ext_html;
            }

            $t_search[]  = $t_int;
            $t_replace[] = $t_ext;
        }

        if ( empty( $t_search ) ) {
            return $p_html;
        }

        return str_replace( $t_search, $t_replace, $p_html );
    }

    // =========================================================================
    // Hooks
    // =========================================================================

    /**
     * Excludes observers from email notifications when a bug moves to an internal status.
     * MantisBT calls this for every potential recipient; return true to suppress the email.
     * $p_notify_type for status changes is the status label with spaces as underscores
     * (e.g. "assigned", "in_progress") — same value passed to email_bug_status_changed().
     */
    public function notify_user_exclude( $p_event, $p_bug_id, $p_notify_type, $p_user_id ) {
        $t_result = db_query(
            'SELECT project_id, internal_status, threshold FROM ' . plugin_table( 'mapping' )
        );

        while ( $t_row = db_fetch_array( $t_result ) ) {
            $t_int_label = str_replace(
                ' ', '_',
                get_enum_element( 'status', (int) $t_row['internal_status'] )
            );

            if ( $p_notify_type !== $t_int_label ) {
                continue;
            }

            // Notify type matches an internal status: check if this user is an observer.
            $t_project_id = (int) $t_row['project_id'];
            $t_ref_project = ( $t_project_id > 0 )
                ? $t_project_id
                : (int) bug_get_field( $p_bug_id, 'project_id' );

            $t_level = access_get_project_level( $t_ref_project, $p_user_id );

            if ( $t_level <= (int) $t_row['threshold'] ) {
                return true; // suppress email for this observer
            }
        }

        return false;
    }

    public function page_footer( $p_event ) {
        echo '<script>'
           . '(function(){'
           .   'document.querySelectorAll("select").forEach(function(s){'
           .     'var seen={};'
           .     's.querySelectorAll("option").forEach(function(o){'
           .       'var t=o.textContent.trim();'
           .       'if(t){if(seen[t]){o.style.display="none";o.disabled=true;}'
           .       'else{seen[t]=true;}}'
           .     '});'
           .   '});'
           . '})()'
           . '</script>' . "\n";
    }

}
