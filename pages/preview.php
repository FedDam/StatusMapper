<?php
# StatusMapper — preview: what a user of a given level sees on a project. A page of its own, away from the mappings.
access_ensure_global_level( config_get( 'manage_plugin_threshold' ) );

require_once dirname( __DIR__ ) . '/core/config_helpers.php';

$t_page = plugin_page( 'config', true );

$t_rows = array();
$t_result = db_query( 'SELECT id, project_id, internal_status, external_status, threshold FROM ' . plugin_table( 'mapping' )
    . ' ORDER BY project_id ASC, internal_status ASC' );
while ( $t_row = db_fetch_array( $t_result ) ) {
    $t_rows[] = $t_row;
}
$t_status_enum = MantisEnum::getAssocArrayIndexedByValues( config_get( 'status_enum_string' ) );
$t_access_levels = MantisEnum::getAssocArrayIndexedByValues( config_get( 'access_levels_enum_string' ) );
foreach ( $t_access_levels as $t_val => $t_name ) {
    $t_access_levels[ $t_val ] = get_enum_element( 'access_levels', $t_val );
}
$t_projects = project_get_all_rows();

$t_preview_project = gpc_get_int( 'preview_project', 0 );
$t_preview_level   = gpc_get_int( 'preview_level', REPORTER );
$t_preview         = statusmapper_effective( $t_rows, $t_preview_project, $t_preview_level );

layout_page_header( plugin_lang_get( 'preview_title' ) );
layout_page_begin();
print_manage_menu( 'manage_plugin_page.php' );
?>
<link rel="stylesheet" href="<?php echo string_attribute( plugin_file( 'statusmapper.css' ) . '&v=' . filemtime( dirname( __DIR__ ) . '/files/statusmapper.css' ) ) ?>">

<div class="col-md-12 col-xs-12">
    <div class="space-10"></div>
    <div class="widget-box widget-color-blue2">
        <div class="widget-header widget-header-small">
            <h4 class="widget-title lighter"><?php echo plugin_lang_get( 'preview_title' ) ?></h4>
        </div>
        <div class="widget-body">
            <div class="widget-toolbox padding-8 clearfix"><a class="btn btn-info btn-white btn-round btn-sm" href="<?php echo string_attribute( $t_page ) ?>"><?php echo plugin_lang_get( 'back_to_mappings' ) ?></a></div>
            <div class="widget-main">
            <form method="get" action="plugin.php" class="sm-sentence">
                <input type="hidden" name="page" value="StatusMapper/preview">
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
                    <noscript><input type="submit" class="btn btn-default btn-white btn-round btn-sm" value="<?php echo plugin_lang_get( 'show' ) ?>"></noscript></div>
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
<script src="<?php echo string_attribute( plugin_file( 'statusmapper_config.js' ) . '&v=' . filemtime( dirname( __DIR__ ) . '/files/statusmapper_config.js' ) ) ?>"></script>

<?php layout_page_end(); ?>
