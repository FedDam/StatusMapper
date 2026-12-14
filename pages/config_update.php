<?php
# StatusMapper: form actions of the configuration page.
access_ensure_global_level( config_get( 'manage_plugin_threshold' ) );

$t_page = plugin_page( 'config', true );


$t_action = gpc_get_string( 'action', '' );

if ( $t_action === 'add' || $t_action === 'update' ) {
    form_security_validate( 'plugin_StatusMapper_' . $t_action );
    $t_id              = gpc_get_int( 'mapping_id', 0 );
    $t_project_id      = gpc_get_int( 'project_id', 0 );
    $t_internal_status = gpc_get_int( 'internal_status' );
    $t_external_status = gpc_get_int( 'external_status' );
    $t_threshold       = gpc_get_int( 'threshold', REPORTER );
    form_security_purge( 'plugin_StatusMapper_' . $t_action );
    $t_back = $t_action === 'update' ? '&mapping_id=' . $t_id : '';

    if ( $t_internal_status === $t_external_status ) {
        print_header_redirect( $t_page . $t_back . '&err=same_status' );
    }
    $t_check = db_query(
        'SELECT id FROM ' . plugin_table( 'mapping' )
        . ' WHERE project_id = ' . db_param() . ' AND internal_status = ' . db_param() . ' AND id <> ' . db_param(),
        array( $t_project_id, $t_internal_status, $t_id )
    );
    if ( db_num_rows( $t_check ) > 0 ) {
        print_header_redirect( $t_page . $t_back . '&err=duplicate_mapping' );
    }

    if ( $t_action === 'add' ) {
        db_query(
            'INSERT INTO ' . plugin_table( 'mapping' ) . ' (project_id, internal_status, external_status, threshold)'
            . ' VALUES (' . db_param() . ', ' . db_param() . ', ' . db_param() . ', ' . db_param() . ')',
            array( $t_project_id, $t_internal_status, $t_external_status, $t_threshold )
        );
    } else {
        db_query(
            'UPDATE ' . plugin_table( 'mapping' ) . ' SET project_id = ' . db_param() . ', internal_status = ' . db_param()
            . ', external_status = ' . db_param() . ', threshold = ' . db_param() . ' WHERE id = ' . db_param(),
            array( $t_project_id, $t_internal_status, $t_external_status, $t_threshold, $t_id )
        );
    }
    print_header_redirect( $t_page . '&msg=saved' );
}

if ( $t_action === 'delete' ) {
    form_security_validate( 'plugin_StatusMapper_delete' );
    db_query( 'DELETE FROM ' . plugin_table( 'mapping' ) . ' WHERE id = ' . db_param(), array( gpc_get_int( 'mapping_id' ) ) );
    form_security_purge( 'plugin_StatusMapper_delete' );
    print_header_redirect( $t_page . '&msg=deleted' );
}

print_header_redirect( $t_page );
