<?php
/** Gutenberg text-only editing regression, without WordPress bootstrap. */
error_reporting(E_ALL);
define('ABSPATH', __DIR__);
function sanitize_text_field($s) { return preg_replace('/[\r\n\t]+/', ' ', strip_tags((string)$s)); }
function esc_html($s) { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
require dirname(__DIR__) . '/includes/class-dendrila-simple-edit-gutenberg.php';
function verify($ok,$message){ if(!$ok){ fwrite(STDERR,"FAIL: ".$message."\n");exit(1); } }
$source = <<<'HTML'
<!-- wp:group {"layout":{"type":"constrained"}} -->
<div class="wp-block-group">
<!-- wp:paragraph -->
<p>Bonjour tout le monde !</p>
<!-- /wp:paragraph -->
<!-- wp:heading {"level":2} -->
<h2 class="wp-block-heading">Titre original</h2>
<!-- /wp:heading -->
<!-- wp:woocommerce/checkout -->
<div class="woocommerce-checkout-block"><p>Ne touchez jamais ce texte</p></div>
<!-- /wp:woocommerce/checkout -->
<!-- wp:paragraph -->
<p>Paragraphe <strong>formaté</strong> à préserver.</p>
<!-- /wp:paragraph -->
</div>
<!-- /wp:group -->
HTML;
$blocks=Dendrila_Simple_Edit_Gutenberg::editable_blocks($source);
verify(count($blocks)===5,'Five editable runs; formatted tags and Woo markup remain protected');
verify(Dendrila_Simple_Edit_Gutenberg::supports($source),'Existing Gutenberg content recognized');
$updated=Dendrila_Simple_Edit_Gutenberg::apply_edits($source,array(
    'Bonjour & bienvenue','Un nouveau titre','Paragraphe ','formaté',' à préserver.'));
verify(is_string($updated),'Gutenberg edit accepted');
verify(strpos($updated,'<p>Bonjour &amp; bienvenue</p>')!==false,'HTML escaped');
verify(strpos($updated,'<h2 class="wp-block-heading">Un nouveau titre</h2>')!==false,'Wrapper retained');
verify(strpos($updated,'<div class="woocommerce-checkout-block"><p>Ne touchez jamais ce texte</p></div>')!==false,'Woo markup preserved');
verify(Dendrila_Simple_Edit_Gutenberg::is_safe_transition($source,$updated),'Text-only proposal accepted');
verify(!Dendrila_Simple_Edit_Gutenberg::is_safe_transition($source,str_replace('woocommerce-checkout-block','tampered',$updated)),'Immutable third-party block rejected');
verify(!Dendrila_Simple_Edit_Gutenberg::is_safe_transition($source,str_replace('wp-block-group','broken',$updated)),'Layout change rejected');
verify(Dendrila_Simple_Edit_Gutenberg::apply_edits($source,array(0=>'missing another'))===false,'Missing value rejected');
verify(Dendrila_Simple_Edit_Gutenberg::apply_edits($source,array('a',array('b'),'Paragraphe ','formaté',' à préserver.'))===false,'Array injection rejected');
verify(Dendrila_Simple_Edit_Gutenberg::apply_edits($source,array('a','b','c','d','e','extra'))===false,'Extra value rejected');
verify(Dendrila_Simple_Edit_Gutenberg::apply_edits($source,array('Bonjour tout le monde !','Titre original','Paragraphe ','formaté',' à préserver.'))===$source,'Unchanged bytes retained');
verify(!Dendrila_Simple_Edit_Gutenberg::supports('<!-- wp:woocommerce/checkout --><div>Cart</div><!-- /wp:woocommerce/checkout -->'),'Layout-only page protected');
$listing='<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>Premier point</li><!-- /wp:list-item --></ul><!-- /wp:list -->';
verify(count(Dendrila_Simple_Edit_Gutenberg::editable_blocks($listing))===1,'List-item text supported');
verify(strpos($updated,'<p>Paragraphe <strong>formaté</strong> à préserver.</p>')!==false,'Inline formatting and spaces retained');
$formatted=Dendrila_Simple_Edit_Gutenberg::apply_edits($source,array('Bonjour tout le monde !','Titre original','Paragraphe ','nouveau',' à préserver.'));
verify(strpos($formatted,'<strong>nouveau</strong>')!==false,'Formatted run can be edited without changing markup');
verify(Dendrila_Simple_Edit_Gutenberg::uses_block_fields('<!-- wp:woocommerce/checkout /-->'),'Dynamic-only page supports surrounding text');
$dynamic='<!-- wp:woocommerce/checkout /-->';
$edited=Dendrila_Simple_Edit_Gutenberg::edit_page($dynamic,array(),'Introduction','Conclusion');
verify(is_string($edited)&&strpos($edited,$dynamic)!==false,'Dynamic block bytes preserved when adding text');
echo "OK: Gutenberg simple text edits preserve surrounding blocks and reject manipulation\n";
