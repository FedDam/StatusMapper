<?php
# StatusMapper — shows some users an external status in place of an internal one. Creating statuses is
# CustomStatuses' job, not this plugin's.
# Same permission MantisBT requires to manage plugins (default ADMINISTRATOR).
access_ensure_global_level( config_get( 'manage_plugin_threshold' ) );

$t_page = plugin_page( 'config', true );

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

// ── Actions ──────────────────────────────────────────────────────────────────

$t_action = gpc_get_string( 'action', '' );

if ( $t_action === 'add' || $t_action === 'update' ) {
    form_security_validate( 'status_mapper_' . $t_action );
    $t_id              = gpc_get_int( 'mapping_id', 0 );
    $t_project_id      = gpc_get_int( 'project_id', 0 );
    $t_internal_status = gpc_get_int( 'internal_status' );
    $t_external_status = gpc_get_int( 'external_status' );
    $t_threshold       = gpc_get_int( 'threshold', REPORTER );
    form_security_purge( 'status_mapper_' . $t_action );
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
    form_security_validate( 'status_mapper_delete' );
    db_query( 'DELETE FROM ' . plugin_table( 'mapping' ) . ' WHERE id = ' . db_param(), array( gpc_get_int( 'mapping_id' ) ) );
    form_security_purge( 'status_mapper_delete' );
    print_header_redirect( $t_page . '&msg=deleted' );
}

// Only known messages: the parameters come from the URL.
$t_err = gpc_get_string( 'err', '' );
if ( !in_array( $t_err, array( 'duplicate_mapping', 'same_status' ), true ) ) {
    $t_err = '';
}
$t_msg = gpc_get_string( 'msg', '' );
if ( !in_array( $t_msg, array( 'saved', 'deleted' ), true ) ) {
    $t_msg = '';
}

// ── Data ─────────────────────────────────────────────────────────────────────

$t_rows = array();
$t_result = db_query( 'SELECT id, project_id, internal_status, external_status, threshold FROM ' . plugin_table( 'mapping' )
    . ' ORDER BY project_id ASC, internal_status ASC' );
while ( $t_row = db_fetch_array( $t_result ) ) {
    $t_rows[] = $t_row;
}

$t_edit_row = null;
foreach ( $t_rows as $t_row ) {
    if ( (int) $t_row['id'] === gpc_get_int( 'mapping_id', 0 ) ) {
        $t_edit_row = $t_row;
    }
}

$t_status_enum = MantisEnum::getAssocArrayIndexedByValues( config_get( 'status_enum_string' ) );
$t_status_labels = array();
foreach ( $t_status_enum as $t_val => $t_name ) {
    $t_status_labels[ $t_val ] = get_enum_element( 'status', $t_val );
}

$t_access_levels = MantisEnum::getAssocArrayIndexedByValues( config_get( 'access_levels_enum_string' ) );
foreach ( $t_access_levels as $t_val => $t_name ) {
    $t_access_levels[ $t_val ] = get_enum_element( 'access_levels', $t_val );
}

$t_projects = project_get_all_rows();

# Project rows overriding an "all projects" row for the same internal status.
$t_overrides = array();
foreach ( $t_rows as $t_row ) {
    if ( (int) $t_row['project_id'] > 0 ) {
        $t_overrides[ (int) $t_row['internal_status'] ][] = statusmapper_project_name( $t_row['project_id'] );
    }
}

# Preview
$t_preview_project = gpc_get_int( 'preview_project', 0 );
$t_preview_level   = gpc_get_int( 'preview_level', REPORTER );
$t_preview         = statusmapper_effective( $t_rows, $t_preview_project, $t_preview_level );

$t_form = $t_edit_row !== null ? $t_edit_row
    : array( 'id' => 0, 'project_id' => 0, 'internal_status' => key( $t_status_enum ), 'external_status' => key( $t_status_enum ), 'threshold' => REPORTER );

layout_page_header( plugin_lang_get( 'plugin_name' ) );
layout_page_begin();
print_manage_menu( 'manage_plugin_page.php' );
?>
<link rel="stylesheet" href="<?php echo string_attribute( plugin_file( 'statusmapper.css' ) ) ?>">

<div class="col-md-12 col-xs-12">

    <?php if ( $t_err !== '' ): ?>
    <div class="space-10"></div>
    <div class="alert alert-danger"><?php echo plugin_lang_get( $t_err ) ?></div>
    <?php endif ?>
    <?php if ( $t_msg !== '' ): ?>
    <div class="space-10"></div>
    <div class="alert alert-success"><?php echo plugin_lang_get( 'msg_' . $t_msg ) ?></div>
    <?php endif ?>

    <div class="space-10"></div>
    <div class="alert alert-info sm-intro"><?php echo plugin_lang_get( 'intro' ) ?></div>

    <!-- Mappings, one sentence each -->
    <div class="widget-box widget-color-blue2">
        <div class="widget-header widget-header-small">
            <h4 class="widget-title lighter"><?php echo plugin_lang_get( 'mappings_title' ) ?></h4>
        </div>
        <div class="widget-body"><div class="widget-main no-padding">
            <table class="table table-condensed table-hover sm-table">
                <tbody>
                <?php if ( empty( $t_rows ) ): ?>
                    <tr><td class="center sm-muted"><?php echo plugin_lang_get( 'no_mappings' ) ?></td></tr>
                <?php endif ?>
                <?php foreach ( $t_rows as $t_row ): ?>
                    <?php $t_thr = (int) $t_row['threshold']; ?>
                    <tr<?php echo ( $t_edit_row && (int) $t_edit_row['id'] === (int) $t_row['id'] ) ? ' class="info"' : '' ?>>
                        <td class="sm-project"><?php echo string_html_specialchars( statusmapper_project_name( $t_row['project_id'] ) ) ?></td>
                        <td class="sm-flow">
                            <?php echo statusmapper_pill( (int) $t_row['internal_status'] ) ?>
                            <span class="sm-arrow"><?php echo plugin_lang_get( 'shown_as' ) ?></span>
                            <?php echo statusmapper_pill( (int) $t_row['external_status'] ) ?>
                            <?php if ( (int) $t_row['project_id'] === 0 && isset( $t_overrides[ (int) $t_row['internal_status'] ] ) ): ?>
                                <div class="sm-muted"><?php echo sprintf( plugin_lang_get( 'overridden_in' ),
                                    string_html_specialchars( implode( ', ', $t_overrides[ (int) $t_row['internal_status'] ] ) ) ) ?></div>
                            <?php endif ?>
                        </td>
                        <td class="sm-who"><?php echo sprintf( plugin_lang_get( 'to_users_up_to' ),
                            string_html_specialchars( isset( $t_access_levels[ $t_thr ] ) ? $t_access_levels[ $t_thr ] : $t_thr ) ) ?></td>
                        <td class="sm-actions">
                            <a href="<?php echo string_attribute( $t_page . '&mapping_id=' . (int) $t_row['id'] ) ?>" class="btn btn-xs btn-white btn-primary"><?php echo plugin_lang_get( 'edit' ) ?></a>
                            <form method="post" action="<?php echo plugin_page( 'config' ) ?>" class="sm-inline sm-confirm"
                                  data-confirm="<?php echo string_attribute( plugin_lang_get( 'confirm_delete' ) ) ?>">
                                <?php echo form_security_field( 'status_mapper_delete' ) ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="mapping_id" value="<?php echo (int) $t_row['id'] ?>">
                                <button type="submit" class="btn btn-xs btn-white btn-danger"><?php echo plugin_lang_get( 'delete' ) ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div></div>
    </div>

    <div class="row">
    <!-- New / edit mapping, as a sentence -->
    <div class="col-md-6 col-xs-12">
    <div class="space-10"></div>
    <div class="widget-box <?php echo $t_edit_row ? 'widget-color-orange' : 'widget-color-green' ?>">
        <div class="widget-header widget-header-small">
            <h4 class="widget-title lighter"><?php echo plugin_lang_get( $t_edit_row ? 'edit_mapping_title' : 'add_mapping_title' ) ?></h4>
        </div>
        <div class="widget-body"><div class="widget-main">
            <form method="post" action="<?php echo plugin_page( 'config' ) ?>" class="sm-sentence">
                <?php echo form_security_field( $t_edit_row ? 'status_mapper_update' : 'status_mapper_add' ) ?>
                <input type="hidden" name="action" value="<?php echo $t_edit_row ? 'update' : 'add' ?>">
                <input type="hidden" name="mapping_id" value="<?php echo (int) $t_form['id'] ?>">
                <div class="sm-line"><span><?php echo plugin_lang_get( 's_in' ) ?></span>
                    <select name="project_id" class="form-control input-sm">
                        <option value="0"><?php echo plugin_lang_get( 'all_projects' ) ?></option>
                        <?php foreach ( $t_projects as $t_proj ): ?>
                            <option value="<?php echo (int) $t_proj['id'] ?>" <?php echo (int) $t_proj['id'] === (int) $t_form['project_id'] ? 'selected' : '' ?>><?php echo string_html_specialchars( $t_proj['name'] ) ?></option>
                        <?php endforeach ?>
                    </select></div>
                <div class="sm-line"><span><?php echo plugin_lang_get( 's_users' ) ?></span>
                    <select name="threshold" class="form-control input-sm">
                        <?php foreach ( $t_access_levels as $t_val => $t_label ): ?>
                            <option value="<?php echo (int) $t_val ?>" <?php echo (int) $t_val === (int) $t_form['threshold'] ? 'selected' : '' ?>><?php echo string_html_specialchars( $t_label ) ?></option>
                        <?php endforeach ?>
                    </select></div>
                <div class="sm-line"><span><?php echo plugin_lang_get( 's_see' ) ?></span>
                    <select name="internal_status" class="form-control input-sm">
                        <?php foreach ( $t_status_labels as $t_val => $t_label ): ?>
                            <option value="<?php echo (int) $t_val ?>" <?php echo (int) $t_val === (int) $t_form['internal_status'] ? 'selected' : '' ?>><?php echo string_html_specialchars( $t_label ) ?></option>
                        <?php endforeach ?>
                    </select></div>
                <div class="sm-line"><span><?php echo plugin_lang_get( 's_as' ) ?></span>
                    <select name="external_status" class="form-control input-sm">
                        <?php foreach ( $t_status_labels as $t_val => $t_label ): ?>
                            <option value="<?php echo (int) $t_val ?>" <?php echo (int) $t_val === (int) $t_form['external_status'] ? 'selected' : '' ?>><?php echo string_html_specialchars( $t_label ) ?></option>
                        <?php endforeach ?>
                    </select></div>
                <div class="sm-muted"><?php echo plugin_lang_get( 'help_threshold' ) ?></div>
                <div class="sm-buttons">
                    <input type="submit" class="btn btn-primary btn-sm" value="<?php echo plugin_lang_get( $t_edit_row ? 'save_mapping' : 'add_mapping' ) ?>">
                    <?php if ( $t_edit_row ): ?><a href="<?php echo string_attribute( $t_page ) ?>" class="btn btn-default btn-sm"><?php echo plugin_lang_get( 'cancel' ) ?></a><?php endif ?>
                </div>
            </form>
        </div></div>
    </div>
    </div>

    <!-- Preview: what a user of a given level sees on a project -->
    <div class="col-md-6 col-xs-12">
    <div class="space-10"></div>
    <div class="widget-box widget-color-blue2">
        <div class="widget-header widget-header-small">
            <h4 class="widget-title lighter"><?php echo plugin_lang_get( 'preview_title' ) ?></h4>
        </div>
        <div class="widget-body"><div class="widget-main">
            <form method="get" action="plugin.php" class="sm-sentence">
                <input type="hidden" name="page" value="StatusMapper/config">
                <div class="sm-line"><span><?php echo plugin_lang_get( 'p_user' ) ?></span>
                    <select name="preview_level" class="form-control input-sm sm-autosubmit">
                        <?php foreach ( $t_access_levels as $t_val => $t_label ): ?>
                            <option value="<?php echo (int) $t_val ?>" <?php echo (int) $t_val === $t_preview_level ? 'selected' : '' ?>><?php echo string_html_specialchars( $t_label ) ?></option>
                        <?php endforeach ?>
                    </select></div>
                <div class="sm-line"><span><?php echo plugin_lang_get( 'p_project' ) ?></span>
                    <select name="preview_project" class="form-control input-sm sm-autosubmit">
                        <option value="0"><?php echo plugin_lang_get( 'all_projects' ) ?></option>
                        <?php foreach ( $t_projects as $t_proj ): ?>
                            <option value="<?php echo (int) $t_proj['id'] ?>" <?php echo (int) $t_proj['id'] === $t_preview_project ? 'selected' : '' ?>><?php echo string_html_specialchars( $t_proj['name'] ) ?></option>
                        <?php endforeach ?>
                    </select>
                    <noscript><input type="submit" class="btn btn-xs" value="<?php echo plugin_lang_get( 'show' ) ?>"></noscript></div>
            </form>
            <table class="table table-condensed sm-preview">
                <thead><tr><th><?php echo plugin_lang_get( 'p_real' ) ?></th><th><?php echo plugin_lang_get( 'p_seen' ) ?></th></tr></thead>
                <tbody>
                <?php foreach ( $t_status_enum as $t_val => $t_name ): ?>
                    <tr<?php echo isset( $t_preview[ $t_val ] ) ? ' class="sm-mapped"' : '' ?>>
                        <td><?php echo statusmapper_pill( $t_val ) ?></td>
                        <td><?php echo isset( $t_preview[ $t_val ] ) ? '→ ' . statusmapper_pill( $t_preview[ $t_val ] ) : '<span class="sm-muted">' . plugin_lang_get( 'p_same' ) . '</span>' ?></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div></div>
    </div>
    </div>
    </div>
</div>
<script src="<?php echo string_attribute( plugin_file( 'statusmapper_config.js' ) ) ?>"></script>

<?php layout_page_end(); ?>
