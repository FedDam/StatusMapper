<?php
# Helpers shared by the configuration page and the preview page.

function statusmapper_hex( $p_color ) {
    if ( preg_match( '/^#[0-9a-fA-F]{6}$/', $p_color ) ) {
        return strtolower( $p_color );
    }
    if ( preg_match( '/^#([0-9a-fA-F])([0-9a-fA-F])([0-9a-fA-F])$/', $p_color, $m ) ) {
        return strtolower( '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3] );
    }
    return '#eeeeee';
}

/** A status drawn as a pill in its own color. */
function statusmapper_pill( $p_value, $p_project_id = ALL_PROJECTS ) {
    $t_bg = statusmapper_hex( get_status_color( $p_value, null, $p_project_id ) );
    $t_hex = ltrim( $t_bg, '#' );
    $t_luma = 0.299 * hexdec( substr( $t_hex, 0, 2 ) ) + 0.587 * hexdec( substr( $t_hex, 2, 2 ) ) + 0.114 * hexdec( substr( $t_hex, 4, 2 ) );
    return '<span class="sm-pill" style="background:' . $t_bg . ';color:' . ( $t_luma > 150 ? '#222' : '#fff' ) . '">'
        . string_html_specialchars( get_enum_element( 'status', $p_value, null, $p_project_id ) ) . '</span>';
}

function statusmapper_project_name( $p_project_id ) {
    return (int) $p_project_id === 0 ? plugin_lang_get( 'all_projects' ) : project_get_name( $p_project_id, false );
}

/** Mapping that applies to a user of level $p_level on project $p_project_id: project row wins over "all projects". */
function statusmapper_effective( array $p_rows, $p_project_id, $p_level ) {
    $t_map = array();
    foreach ( array( (int) $p_project_id, 0 ) as $t_pid ) {
        foreach ( $p_rows as $t_row ) {
            $t_int = (int) $t_row['internal_status'];
            if ( (int) $t_row['project_id'] !== $t_pid || isset( $t_map[ $t_int ] ) ) {
                continue;
            }
            # The most specific row decides, even when its threshold excludes this level.
            $t_map[ $t_int ] = $p_level <= (int) $t_row['threshold'] ? (int) $t_row['external_status'] : null;
        }
    }
    return array_filter( $t_map, function ( $v ) { return $v !== null; } );
}
