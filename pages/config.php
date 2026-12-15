<?php
# StatusMapper — shows some users an external status in place of an internal one. Creating statuses is
# CustomStatuses' job, not this plugin's.
# Same permission MantisBT requires to manage plugins (default ADMINISTRATOR).
access_ensure_global_level( config_get( 'manage_plugin_threshold' ) );

$t_page = plugin_page( 'config', true );

require_once dirname( __DIR__ ) . '/core/config_helpers.php';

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

# Colors of every status, for the example and the preview (drawn by the script).
$t_pills = array();
foreach ( $t_status_labels as $t_val => $t_label ) {
    $t_bg = statusmapper_hex( get_status_color( $t_val, null, ALL_PROJECTS ) );
    $t_hex = ltrim( $t_bg, '#' );
    $t_luma = 0.299 * hexdec( substr( $t_hex, 0, 2 ) ) + 0.587 * hexdec( substr( $t_hex, 2, 2 ) ) + 0.114 * hexdec( substr( $t_hex, 4, 2 ) );
    $t_pills[ $t_val ] = array( 'l' => $t_label, 'bg' => $t_bg, 'fg' => $t_luma > 150 ? '#222' : '#fff' );
}
$t_rows_js = array();
foreach ( $t_rows as $t_row ) {
    $t_rows_js[] = array( 'p' => (int) $t_row['project_id'], 'i' => (int) $t_row['internal_status'], 'e' => (int) $t_row['external_status'], 't' => (int) $t_row['threshold'] );
}

$t_form = $t_edit_row !== null ? $t_edit_row
    : array( 'id' => 0, 'project_id' => 0, 'internal_status' => key( $t_status_enum ), 'external_status' => key( $t_status_enum ), 'threshold' => REPORTER );

layout_page_header( plugin_lang_get( 'plugin_name' ) );
layout_page_begin();
print_manage_menu( 'manage_plugin_page.php' );
?>
<link rel="stylesheet" href="<?php echo string_attribute( plugin_file( 'statusmapper.css' ) . '&v=' . filemtime( dirname( __DIR__ ) . '/files/statusmapper.css' ) ) ?>">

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
        <div class="widget-body">
            <div class="widget-toolbox padding-8 clearfix"><button type="button" class="btn btn-info btn-white btn-round btn-sm sm-open-preview"><?php echo plugin_lang_get( 'preview_link' ) ?></button>
                <button type="button" class="btn btn-success btn-white btn-round btn-sm sm-open-modal"><?php echo plugin_lang_get( 'add_mapping_title' ) ?></button></div>
            <div class="widget-main no-padding">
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
                            <a href="<?php echo string_attribute( $t_page . '&mapping_id=' . (int) $t_row['id'] ) ?>" class="btn btn-primary btn-white btn-round btn-xs"><?php echo plugin_lang_get( 'edit' ) ?></a>
                            <form method="post" action="<?php echo plugin_page( 'config_update' ) ?>" class="sm-inline sm-confirm"
                                  data-confirm="<?php echo string_attribute( plugin_lang_get( 'confirm_delete' ) ) ?>">
                                <?php echo form_security_field( 'plugin_StatusMapper_delete' ) ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="mapping_id" value="<?php echo (int) $t_row['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-white btn-round btn-xs"><?php echo plugin_lang_get( 'delete' ) ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div></div>
    </div>

    <!-- New / edit mapping: a modal. It opens by itself when editing, or when an error comes back. -->
    <div id="sm-data" style="display:none" data-statuses="<?php echo string_attribute( json_encode( $t_pills ) ) ?>"></div>
    <div class="modal fade" id="sm-modal" tabindex="-1" role="dialog" data-open="<?php echo ( $t_edit_row || $t_err !== '' ) ? '1' : '0' ?>"
         data-reload="<?php echo ( $t_edit_row || $t_err !== '' ) ? '1' : '0' ?>" data-base="<?php echo string_attribute( $t_page ) ?>">
        <div class="modal-dialog" role="document"><div class="modal-content">
            <button type="button" class="close sm-close-modal" aria-label="Close">&times;</button>
    <div class="widget-box <?php echo $t_edit_row ? 'widget-color-orange' : 'widget-color-green' ?>">
        <div class="widget-header widget-header-small">
            <h4 class="widget-title lighter"><?php echo plugin_lang_get( $t_edit_row ? 'edit_mapping_title' : 'add_mapping_title' ) ?></h4>
        </div>
        <div class="widget-body"><div class="widget-main">
            <form method="post" action="<?php echo plugin_page( 'config_update' ) ?>" class="sm-sentence">
                <?php echo form_security_field( $t_edit_row ? 'plugin_StatusMapper_update' : 'plugin_StatusMapper_add' ) ?>
                <input type="hidden" name="action" value="<?php echo $t_edit_row ? 'update' : 'add' ?>">
                <input type="hidden" name="mapping_id" value="<?php echo (int) $t_form['id'] ?>">
                <div class="sm-step">
                    <label class="sm-label"><?php echo plugin_lang_get( 'q_which' ) ?></label>
                    <div class="sm-pair">
                        <select name="internal_status" class="form-control input-sm sm-from">
                            <?php foreach ( $t_status_labels as $t_val => $t_label ): ?>
                                <option value="<?php echo (int) $t_val ?>" <?php echo (int) $t_val === (int) $t_form['internal_status'] ? 'selected' : '' ?>><?php echo string_html_specialchars( $t_label ) ?></option>
                            <?php endforeach ?>
                        </select>
                        <span class="sm-arrow-big">→</span>
                        <select name="external_status" class="form-control input-sm sm-to">
                            <?php foreach ( $t_status_labels as $t_val => $t_label ): ?>
                                <option value="<?php echo (int) $t_val ?>" <?php echo (int) $t_val === (int) $t_form['external_status'] ? 'selected' : '' ?>><?php echo string_html_specialchars( $t_label ) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="sm-example"><span class="sm-muted"><?php echo plugin_lang_get( 'example' ) ?></span>
                        <span class="sm-ex-from"></span> <span class="sm-arrow">→</span> <span class="sm-ex-to"></span></div>
                </div>
                <div class="sm-step">
                    <label class="sm-label"><?php echo plugin_lang_get( 'q_who' ) ?></label>
                    <select name="threshold" class="form-control input-sm">
                        <?php foreach ( $t_access_levels as $t_val => $t_label ): ?>
                            <option value="<?php echo (int) $t_val ?>" <?php echo (int) $t_val === (int) $t_form['threshold'] ? 'selected' : '' ?>><?php echo string_html_specialchars( $t_label ) ?></option>
                        <?php endforeach ?>
                    </select>
                    <div class="sm-muted"><?php echo plugin_lang_get( 'help_who' ) ?></div>
                </div>
                <div class="sm-step">
                    <label class="sm-label"><?php echo plugin_lang_get( 'q_where' ) ?></label>
                    <select name="project_id" class="form-control input-sm">
                        <option value="0"><?php echo plugin_lang_get( 'all_projects' ) ?></option>
                        <?php foreach ( $t_projects as $t_proj ): ?>
                            <option value="<?php echo (int) $t_proj['id'] ?>" <?php echo (int) $t_proj['id'] === (int) $t_form['project_id'] ? 'selected' : '' ?>><?php echo string_html_specialchars( $t_proj['name'] ) ?></option>
                        <?php endforeach ?>
                    </select>
                    <div class="sm-muted"><?php echo plugin_lang_get( 'help_where' ) ?></div>
                </div>
                <div class="sm-buttons">
                    <input type="submit" class="btn btn-primary btn-white btn-round btn-sm" value="<?php echo plugin_lang_get( $t_edit_row ? 'save_mapping' : 'add_mapping' ) ?>">
                    <?php if ( $t_edit_row ): ?><a href="<?php echo string_attribute( $t_page ) ?>" class="btn btn-default btn-white btn-round btn-sm"><?php echo plugin_lang_get( 'cancel' ) ?></a><?php endif ?>
                </div>
            </form>
        </div></div>
    </div>
        </div></div>
    </div>
    <!-- Preview: what a user of a given level sees on a project (computed on the page, no reload) -->
    <div class="modal fade" id="sm-preview-modal" tabindex="-1" role="dialog" data-rows="<?php echo string_attribute( json_encode( $t_rows_js ) ) ?>">
        <div class="modal-dialog" role="document"><div class="modal-content">
            <button type="button" class="close sm-close-modal" aria-label="Close">&times;</button>
            <div class="widget-box widget-color-blue2">
                <div class="widget-header widget-header-small">
                    <h4 class="widget-title lighter"><?php echo plugin_lang_get( 'preview_title' ) ?></h4>
                </div>
                <div class="widget-body"><div class="widget-main">
                    <div class="sm-step">
                        <label class="sm-label"><?php echo plugin_lang_get( 'q_who_prev' ) ?></label>
                        <select class="form-control input-sm sm-prev-level">
                            <?php foreach ( $t_access_levels as $t_val => $t_label ): ?>
                                <option value="<?php echo (int) $t_val ?>" <?php echo (int) $t_val === REPORTER ? 'selected' : '' ?>><?php echo string_html_specialchars( $t_label ) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="sm-step">
                        <label class="sm-label"><?php echo plugin_lang_get( 'q_where_prev' ) ?></label>
                        <select class="form-control input-sm sm-prev-project">
                            <option value="0"><?php echo plugin_lang_get( 'all_projects' ) ?></option>
                            <?php foreach ( $t_projects as $t_proj ): ?>
                                <option value="<?php echo (int) $t_proj['id'] ?>"><?php echo string_html_specialchars( $t_proj['name'] ) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <table class="table table-condensed sm-preview">
                        <thead><tr><th><?php echo plugin_lang_get( 'p_real' ) ?></th><th><?php echo plugin_lang_get( 'p_seen' ) ?></th></tr></thead>
                        <tbody class="sm-prev-body" data-same="<?php echo string_attribute( plugin_lang_get( 'p_same' ) ) ?>"></tbody>
                    </table>
                    <div class="sm-buttons"><button type="button" class="btn btn-default btn-white btn-round btn-sm sm-close-modal"><?php echo plugin_lang_get( 'close' ) ?></button></div>
                </div></div>
            </div>
        </div></div>
    </div>
</div>
<script src="<?php echo string_attribute( plugin_file( 'statusmapper_config.js' ) . '&v=' . filemtime( dirname( __DIR__ ) . '/files/statusmapper_config.js' ) ) ?>"></script>

<?php layout_page_end(); ?>
