<?php
// Same permission MantisBT requires to manage plugins (default ADMINISTRATOR).
access_ensure_global_level( config_get( 'manage_plugin_threshold' ) );

// ── Handle POST actions ──────────────────────────────────────────────────────

$t_action = gpc_get_string( 'action', '' );

if ( $t_action === 'add' ) {
    form_security_validate( 'status_mapper_add' );

    $t_project_id      = gpc_get_int( 'project_id', 0 );
    $t_internal_status = gpc_get_int( 'internal_status' );
    $t_external_status = gpc_get_int( 'external_status' );
    $t_threshold       = gpc_get_int( 'threshold', REPORTER );

    $t_check = db_query(
        'SELECT id FROM ' . plugin_table( 'mapping' )
        . ' WHERE project_id = ' . db_param()
        . ' AND internal_status = ' . db_param(),
        array( $t_project_id, $t_internal_status )
    );
    if ( db_num_rows( $t_check ) > 0 ) {
        form_security_purge( 'status_mapper_add' );
        print_header_redirect( plugin_page( 'config', true ) . '&err=duplicate_mapping' );
    }

    db_query(
        'INSERT INTO ' . plugin_table( 'mapping' )
        . ' (project_id, internal_status, external_status, threshold)'
        . ' VALUES (' . db_param() . ', ' . db_param() . ', ' . db_param() . ', ' . db_param() . ')',
        array( $t_project_id, $t_internal_status, $t_external_status, $t_threshold )
    );

    form_security_purge( 'status_mapper_add' );
    print_header_redirect( plugin_page( 'config', true ) );
}

if ( $t_action === 'update' ) {
    form_security_validate( 'status_mapper_update' );

    $t_id              = gpc_get_int( 'mapping_id' );
    $t_project_id      = gpc_get_int( 'project_id', 0 );
    $t_internal_status = gpc_get_int( 'internal_status' );
    $t_external_status = gpc_get_int( 'external_status' );
    $t_threshold       = gpc_get_int( 'threshold', REPORTER );

    // Duplicate check: same project+internal_status on a *different* row
    $t_check = db_query(
        'SELECT id FROM ' . plugin_table( 'mapping' )
        . ' WHERE project_id = ' . db_param()
        . ' AND internal_status = ' . db_param()
        . ' AND id != ' . db_param(),
        array( $t_project_id, $t_internal_status, $t_id )
    );
    if ( db_num_rows( $t_check ) > 0 ) {
        form_security_purge( 'status_mapper_update' );
        print_header_redirect( plugin_page( 'config', true ) . '&mapping_id=' . $t_id . '&err=duplicate_mapping' );
    }

    db_query(
        'UPDATE ' . plugin_table( 'mapping' )
        . ' SET project_id = ' . db_param()
        . ', internal_status = ' . db_param()
        . ', external_status = ' . db_param()
        . ', threshold = ' . db_param()
        . ' WHERE id = ' . db_param(),
        array( $t_project_id, $t_internal_status, $t_external_status, $t_threshold, $t_id )
    );

    form_security_purge( 'status_mapper_update' );
    print_header_redirect( plugin_page( 'config', true ) );
}

if ( $t_action === 'delete' ) {
    form_security_validate( 'status_mapper_delete' );
    $t_id = gpc_get_int( 'mapping_id' );
    db_query(
        'DELETE FROM ' . plugin_table( 'mapping' ) . ' WHERE id = ' . db_param(),
        array( $t_id )
    );
    form_security_purge( 'status_mapper_delete' );
    print_header_redirect( plugin_page( 'config', true ) );
}

// Only known messages: the parameter comes from the URL.
$t_err = gpc_get_string( 'err', '' );
if ( !in_array( $t_err, array( 'duplicate_mapping' ), true ) ) {
    $t_err = '';
}

// ── Fetch data ───────────────────────────────────────────────────────────────

// Edit mode: load the row to pre-fill the edit form
$t_edit_id  = gpc_get_int( 'mapping_id', 0 );
$t_edit_row = null;
if ( $t_edit_id > 0 ) {
    $t_edit_result = db_query(
        'SELECT id, project_id, internal_status, external_status, threshold'
        . ' FROM ' . plugin_table( 'mapping' )
        . ' WHERE id = ' . db_param(),
        array( $t_edit_id )
    );
    if ( db_num_rows( $t_edit_result ) > 0 ) {
        $t_edit_row = db_fetch_array( $t_edit_result );
    }
}

$t_mappings_result = db_query(
    'SELECT id, project_id, internal_status, external_status, threshold'
    . ' FROM ' . plugin_table( 'mapping' )
    . ' ORDER BY project_id ASC, internal_status ASC'
);

$t_status_enum = MantisEnum::getAssocArrayIndexedByValues( config_get( 'status_enum_string' ) );

$t_access_levels = array(
    VIEWER        => get_enum_element( 'access_levels', VIEWER ),
    REPORTER      => get_enum_element( 'access_levels', REPORTER ),
    UPDATER       => get_enum_element( 'access_levels', UPDATER ),
    DEVELOPER     => get_enum_element( 'access_levels', DEVELOPER ),
    MANAGER       => get_enum_element( 'access_levels', MANAGER ),
    ADMINISTRATOR => get_enum_element( 'access_levels', ADMINISTRATOR ),
);

$t_projects = project_get_all_rows();

// ── Output ───────────────────────────────────────────────────────────────────

layout_page_header( plugin_lang_get( 'plugin_name' ) );
layout_page_begin();
print_manage_menu( 'manage_plugin_page.php' );
?>

<div class="col-md-12 col-xs-12">

    <?php if ( $t_err !== '' ): ?>
    <div class="space-10"></div>
    <div class="alert alert-danger">
        <?php echo plugin_lang_get( $t_err ) ?>
    </div>
    <?php endif ?>

    <!-- Mappature attive -->
    <div class="space-10"></div>
    <div class="widget-box widget-color-blue2">
        <div class="widget-header widget-header-small">
            <h4 class="widget-title lighter"><?php echo plugin_lang_get( 'mappings_title' ) ?></h4>
        </div>
        <div class="widget-body"><div class="widget-main no-padding">
            <table class="table table-bordered table-condensed table-striped">
                <thead>
                    <tr>
                        <th><?php echo plugin_lang_get( 'col_project' ) ?></th>
                        <th><?php echo plugin_lang_get( 'col_internal_status' ) ?></th>
                        <th><?php echo plugin_lang_get( 'col_external_status' ) ?></th>
                        <th><?php echo plugin_lang_get( 'col_threshold' ) ?></th>
                        <th><?php echo plugin_lang_get( 'col_actions' ) ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php if ( db_num_rows( $t_mappings_result ) === 0 ): ?>
                    <tr><td colspan="5" class="center"><?php echo plugin_lang_get( 'no_mappings' ) ?></td></tr>
                <?php else: ?>
                    <?php while ( $t_row = db_fetch_array( $t_mappings_result ) ): ?>
                        <?php
                        $t_proj_name = ( $t_row['project_id'] == 0 )
                            ? plugin_lang_get( 'all_projects' )
                            : project_get_name( $t_row['project_id'], false );
                        $t_int_label = isset( $t_status_enum[$t_row['internal_status']] )
                            ? $t_status_enum[$t_row['internal_status']]
                            : $t_row['internal_status'];
                        $t_ext_label = isset( $t_status_enum[$t_row['external_status']] )
                            ? $t_status_enum[$t_row['external_status']]
                            : $t_row['external_status'];
                        $t_thr_val   = (int) $t_row['threshold'];
                        $t_thr_label = isset( $t_access_levels[$t_thr_val] )
                            ? $t_access_levels[$t_thr_val]
                            : $t_thr_val;
                        $t_is_editing = ( (int) $t_row['id'] === $t_edit_id );
                        ?>
                        <tr<?php echo $t_is_editing ? ' class="active"' : '' ?>>
                            <td><?php echo string_html_specialchars( $t_proj_name ) ?></td>
                            <td><?php echo string_html_specialchars( $t_int_label ) ?></td>
                            <td><?php echo string_html_specialchars( $t_ext_label ) ?></td>
                            <td><?php echo string_html_specialchars( $t_thr_label ) . ' (' . $t_thr_val . ')' ?></td>
                            <td class="center" style="white-space:nowrap">
                                <a href="<?php echo string_html_specialchars( plugin_page( 'config', true ) . '&mapping_id=' . (int) $t_row['id'] ) ?>"
                                   class="btn btn-xs btn-primary">
                                    <?php echo plugin_lang_get( 'edit' ) ?>
                                </a>
                                <form method="post" action="<?php echo plugin_page( 'config' ) ?>"
                                      style="display:inline">
                                    <?php echo form_security_field( 'status_mapper_delete' ) ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="mapping_id" value="<?php echo (int) $t_row['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-xs"
                                            onclick="return confirm('<?php echo plugin_lang_get( 'confirm_delete' ) ?>')">
                                        <?php echo plugin_lang_get( 'delete' ) ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endwhile ?>
                <?php endif ?>
                </tbody>
            </table>
        </div></div>
    </div>

    <?php if ( $t_edit_row !== null ): ?>
    <!-- Modifica mappatura -->
    <div class="space-10"></div>
    <div class="widget-box widget-color-orange">
        <div class="widget-header widget-header-small">
            <h4 class="widget-title lighter"><?php echo plugin_lang_get( 'edit_mapping_title' ) ?></h4>
        </div>
        <div class="widget-body"><div class="widget-main no-padding">
            <form method="post" action="<?php echo plugin_page( 'config' ) ?>">
                <?php echo form_security_field( 'status_mapper_update' ) ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="mapping_id" value="<?php echo (int) $t_edit_row['id'] ?>">
                <table class="table table-bordered table-condensed table-striped">
                    <tr>
                        <td class="category" style="width:30%"><?php echo plugin_lang_get( 'col_project' ) ?></td>
                        <td>
                            <select name="project_id" class="input-sm">
                                <option value="0"><?php echo plugin_lang_get( 'all_projects' ) ?></option>
                                <?php foreach ( $t_projects as $t_proj ): ?>
                                    <option value="<?php echo (int) $t_proj['id'] ?>"
                                        <?php echo ( (int) $t_proj['id'] === (int) $t_edit_row['project_id'] ? 'selected' : '' ) ?>>
                                        <?php echo string_html_specialchars( $t_proj['name'] ) ?>
                                    </option>
                                <?php endforeach ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <td class="category"><?php echo plugin_lang_get( 'col_internal_status' ) ?></td>
                        <td>
                            <select name="internal_status" class="input-sm">
                                <?php foreach ( $t_status_enum as $t_val => $t_label ): ?>
                                    <option value="<?php echo (int) $t_val ?>"
                                        <?php echo ( (int) $t_val === (int) $t_edit_row['internal_status'] ? 'selected' : '' ) ?>>
                                        <?php echo string_html_specialchars( $t_label ) ?>
                                    </option>
                                <?php endforeach ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <td class="category"><?php echo plugin_lang_get( 'col_external_status' ) ?></td>
                        <td>
                            <select name="external_status" class="input-sm">
                                <?php foreach ( $t_status_enum as $t_val => $t_label ): ?>
                                    <option value="<?php echo (int) $t_val ?>"
                                        <?php echo ( (int) $t_val === (int) $t_edit_row['external_status'] ? 'selected' : '' ) ?>>
                                        <?php echo string_html_specialchars( $t_label ) ?>
                                    </option>
                                <?php endforeach ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <td class="category"><?php echo plugin_lang_get( 'col_threshold' ) ?></td>
                        <td>
                            <select name="threshold" class="input-sm">
                                <?php foreach ( $t_access_levels as $t_val => $t_label ): ?>
                                    <option value="<?php echo $t_val ?>"
                                        <?php echo ( $t_val === (int) $t_edit_row['threshold'] ? 'selected' : '' ) ?>>
                                        <?php echo string_html_specialchars( $t_label ) . ' (' . $t_val . ')' ?>
                                    </option>
                                <?php endforeach ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="2" class="center">
                            <input type="submit" class="btn btn-primary btn-sm"
                                   value="<?php echo plugin_lang_get( 'save_mapping' ) ?>">
                            <a href="<?php echo string_html_specialchars( plugin_page( 'config', true ) ) ?>"
                               class="btn btn-default btn-sm">
                                <?php echo plugin_lang_get( 'cancel' ) ?>
                            </a>
                        </td>
                    </tr>
                </table>
            </form>
        </div></div>
    </div>
    <?php endif ?>

    <!-- Aggiungi mappatura -->
    <div class="space-10"></div>
    <div class="widget-box widget-color-blue2">
        <div class="widget-header widget-header-small">
            <h4 class="widget-title lighter"><?php echo plugin_lang_get( 'add_mapping_title' ) ?></h4>
        </div>
        <div class="widget-body"><div class="widget-main no-padding">
            <form method="post" action="<?php echo plugin_page( 'config' ) ?>">
                <?php echo form_security_field( 'status_mapper_add' ) ?>
                <input type="hidden" name="action" value="add">
                <table class="table table-bordered table-condensed table-striped">
                    <tr>
                        <td class="category" style="width:30%"><?php echo plugin_lang_get( 'col_project' ) ?></td>
                        <td>
                            <select name="project_id" class="input-sm">
                                <option value="0"><?php echo plugin_lang_get( 'all_projects' ) ?></option>
                                <?php foreach ( $t_projects as $t_proj ): ?>
                                    <option value="<?php echo (int) $t_proj['id'] ?>">
                                        <?php echo string_html_specialchars( $t_proj['name'] ) ?>
                                    </option>
                                <?php endforeach ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <td class="category"><?php echo plugin_lang_get( 'col_internal_status' ) ?></td>
                        <td>
                            <select name="internal_status" class="input-sm">
                                <?php foreach ( $t_status_enum as $t_val => $t_label ): ?>
                                    <option value="<?php echo (int) $t_val ?>">
                                        <?php echo string_html_specialchars( $t_label ) ?>
                                    </option>
                                <?php endforeach ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <td class="category"><?php echo plugin_lang_get( 'col_external_status' ) ?></td>
                        <td>
                            <select name="external_status" class="input-sm">
                                <?php foreach ( $t_status_enum as $t_val => $t_label ): ?>
                                    <option value="<?php echo (int) $t_val ?>">
                                        <?php echo string_html_specialchars( $t_label ) ?>
                                    </option>
                                <?php endforeach ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <td class="category"><?php echo plugin_lang_get( 'col_threshold' ) ?></td>
                        <td>
                            <select name="threshold" class="input-sm">
                                <?php foreach ( $t_access_levels as $t_val => $t_label ): ?>
                                    <option value="<?php echo $t_val ?>"
                                        <?php echo ( $t_val === REPORTER ? 'selected' : '' ) ?>>
                                        <?php echo string_html_specialchars( $t_label ) . ' (' . $t_val . ')' ?>
                                    </option>
                                <?php endforeach ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="2" class="center">
                            <input type="submit" class="btn btn-primary btn-sm"
                                   value="<?php echo plugin_lang_get( 'add_mapping' ) ?>">
                        </td>
                    </tr>
                </table>
            </form>
        </div></div>
    </div>

</div>

<?php layout_page_end(); ?>
