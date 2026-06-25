<?php
/**
 * StatusMapper – Debug page (admin only).
 * /plugin.php?page=StatusMapper/debug
 */

access_ensure_global_level( ADMINISTRATOR );

layout_page_header( 'StatusMapper Debug' );
layout_page_begin();

function sm_yn( $v ) {
    return $v
        ? '<span style="color:green;font-weight:bold">&#10003; SI</span>'
        : '<span style="color:red;font-weight:bold">&#10007; NO</span>';
}

$t_threshold = (int) plugin_config_get( 'observer_threshold' );
$t_user_id   = auth_get_current_user_id();
$t_project   = (int) helper_get_current_project();
$t_global_lv = user_get_access_level( $t_user_id );
$t_enum_str  = config_get( 'status_enum_string' );

// Percorso cartella lang del plugin
$t_plugin_dir = rtrim( config_get_global( 'plugin_path' ), '/\\' )
              . DIRECTORY_SEPARATOR . 'StatusMapper' . DIRECTORY_SEPARATOR;
$t_lang_dir   = $t_plugin_dir . 'lang' . DIRECTORY_SEPARATOR;
$t_lang_it    = $t_lang_dir . 'strings_italian.php';
$t_lang_en    = $t_lang_dir . 'strings_english.php';

// Build label map (stessa logica della callback)
$t_res = db_query(
    'SELECT internal_status, external_status FROM ' . plugin_table( 'mapping' )
);
$t_rows    = array();
$t_lbl_map = array();
while ( $t_row = db_fetch_array( $t_res ) ) {
    $t_ic  = (int) $t_row['internal_status'];
    $t_ec  = (int) $t_row['external_status'];
    $t_il  = get_enum_element( 'status', $t_ic );
    $t_el  = get_enum_element( 'status', $t_ec );
    $t_ok  = ( strpos($t_il,'@')===false && strpos($t_el,'@')===false && $t_il!==$t_el );
    if ( $t_ok ) $t_lbl_map[$t_il] = $t_el;
    $t_rows[] = array('ic'=>$t_ic,'ec'=>$t_ec,'il'=>$t_il,'el'=>$t_el,'ok'=>$t_ok);
}
?>
<div class="col-md-10 col-md-offset-1">
<div class="space-10"></div>
<div class="widget-box widget-color-blue2">
  <div class="widget-header widget-header-small">
    <h4 class="widget-title lighter">StatusMapper v6 &ndash; Diagnostica</h4>
  </div>
  <div class="widget-body"><div class="widget-main no-padding">
  <table class="table table-bordered table-condensed table-striped">
    <tr><td class="category" style="width:45%">Versione plugin</td><td><strong>6.0.0</strong></td></tr>
    <tr><td class="category">PHP session attiva?</td><td><?php echo sm_yn(PHP_SESSION_ACTIVE===session_status()) ?></td></tr>
    <tr><td class="category">User ID corrente</td><td><?php echo (int)$t_user_id ?></td></tr>
    <tr><td class="category">Livello accesso globale</td><td><?php echo $t_global_lv ?></td></tr>
    <tr><td class="category">Soglia osservatori</td><td><?php echo $t_threshold ?></td></tr>
    <tr><td class="category">Utente corrente è osservatore?</td>
      <td><?php echo sm_yn($t_global_lv<=$t_threshold) ?> (<?php echo $t_global_lv ?> &le; <?php echo $t_threshold ?>)</td></tr>
    <tr><td class="category">ob_get_level()</td>
      <td><?php $t_ob=ob_get_level(); echo $t_ob;
        echo $t_ob>=1 ? ' <span style="color:green">&#10003; buffer attivo</span>'
                      : ' <span style="color:red">nessun buffer</span>';
      ?></td></tr>
    <tr><td class="category">Percorso cartella lang</td>
      <td><code><?php echo htmlspecialchars($t_lang_dir,ENT_QUOTES,'UTF-8') ?></code></td></tr>
    <tr><td class="category">strings_italian.php esiste?</td>
      <td><?php echo sm_yn(file_exists($t_lang_it)) ?></td></tr>
    <tr><td class="category">strings_english.php esiste?</td>
      <td><?php echo sm_yn(file_exists($t_lang_en)) ?></td></tr>
    <tr><td class="category">Label map applicata agli osservatori</td>
      <td><?php if(empty($t_lbl_map)){
        echo '<span style="color:red"><strong>VUOTA</strong> — nessuna sostituzione avverrà</span>';
      } else {
        foreach($t_lbl_map as $k=>$v)
          echo '<code>'.htmlspecialchars($k,ENT_QUOTES,'UTF-8').'</code> &rarr; <code>'.htmlspecialchars($v,ENT_QUOTES,'UTF-8').'</code><br>';
      } ?></td></tr>
    <tr><td class="category">Status enum string</td>
      <td style="word-break:break-all"><code><?php echo htmlspecialchars($t_enum_str,ENT_QUOTES,'UTF-8') ?></code></td></tr>
  </table>
  </div></div>
</div>

<div class="space-10"></div>
<div class="widget-box widget-color-blue2">
  <div class="widget-header widget-header-small">
    <h4 class="widget-title lighter">Mappature nel DB</h4>
  </div>
  <div class="widget-body"><div class="widget-main no-padding">
  <table class="table table-bordered table-condensed table-striped">
    <thead>
      <tr><th>Cod. int.</th><th>Label interna</th><th>Cod. est.</th><th>Label esterna</th><th>Usabile?</th></tr>
    </thead>
    <tbody>
    <?php if(empty($t_rows)): ?>
      <tr><td colspan="5" class="center">Nessuna riga nel DB.</td></tr>
    <?php else: foreach($t_rows as $r): ?>
      <tr>
        <td><?php echo $r['ic'] ?></td>
        <td><strong><?php echo htmlspecialchars($r['il'],ENT_QUOTES,'UTF-8') ?></strong></td>
        <td><?php echo $r['ec'] ?></td>
        <td><strong><?php echo htmlspecialchars($r['el'],ENT_QUOTES,'UTF-8') ?></strong></td>
        <td><?php echo sm_yn($r['ok']);
          if(!$r['ok']) echo '<br><small style="color:red">non trovato o label identiche</small>';
        ?></td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>
  </div></div>
</div>

<div class="space-10"></div>
<p class="help-block center">
  Come amministratore (livello <?php echo $t_global_lv ?>) non vedrai mai le sostituzioni.
  Testa con un account segnalatore (livello &le; <?php echo $t_threshold ?>).
</p>
</div>

<?php layout_page_end(); ?>
