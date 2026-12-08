<?php
/** Regression on a disposable WordPress site running Elementor Free. */
$root = getenv('DSE_WP_ROOT');
if (!$root || !is_file($root . '/wp-load.php')) { exit(2); }
define('WP_ADMIN', true);
$_SERVER['HTTP_HOST'] = '127.0.0.1:8098';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['PHP_SELF'] = '/wp-admin/admin.php';
require $root . '/wp-load.php';
if (get_option('dse_plugin_access_test_fixture') !== '1' || !did_action('elementor/loaded')) { exit(2); }

function dse_elementor_assert($ok, $message) {
    if (!$ok) { throw new RuntimeException($message); }
}

$admin = get_user_by('login', 'menu_admin');
$delegate = get_user_by('login', 'menu_simple');
dse_elementor_assert($admin && $delegate, 'Administrator and delegated fixtures exist');
wp_set_current_user($admin->ID);
$ids = array();
$widget = array(
    'id' => 'ee002001', 'elType' => 'container', 'settings' => (object) array('flex_direction'=>'column'),
    'elements' => array(
        array('id' => 'ee002002', 'elType' => 'widget', 'widgetType'=>'heading', 'settings' => array(
            'title' => 'Titre initial', '_margin' => array('unit'=>'px','top'=>'20'),
            'link' => array('url'=>'https://example.test/initial','is_external'=>'on'),
        ), 'elements' => array()),
        array('id' => 'ee002003', 'elType' => 'widget', 'widgetType'=>'html', 'settings' => array(
            'html' => '<details><summary>Conserver ce widget</summary></details>',
        ), 'elements' => array()),
        array('id' => 'ee002004', 'elType' => 'widget', 'widgetType'=>'text-editor', 'settings' => array(
            'editor' => '<p>Texte lié</p>', '__dynamic__' => array('editor'=>'[elementor-tag id="ee100001" name="post-title" settings="%7B%7D"]'),
        ), 'elements' => array()),
        array('id' => 'ee002005', 'elType' => 'widget', 'widgetType'=>'icon-list', 'settings' => array(
            'icon_list' => array(array('_id'=>'i000001','text'=>'Ligne initiale','link'=>array('url'=>'#suite'))),
        ), 'elements' => array()),
        array('id' => 'ee002006', 'elType' => 'widget', 'widgetType'=>'e-paragraph', 'settings' => array(
            'paragraph' => array('$$type'=>'escaped-html','value'=>'Paragraphe atomique'),
        ), 'elements' => array()),
        array('id' => 'ee002007', 'elType' => 'widget', 'widgetType'=>'addon-not-installed', 'settings' => (object) array(
            'unrecognized' => (object) array(),
        ), 'elements' => array()),
    ),
);
$raw = wp_json_encode(array($widget));
$option = get_option('elementor_cpt_support', array('page'));
$modules = Dendrila_Simple_Edit_Modules::settings();
update_option(Dendrila_Simple_Edit_Modules::OPTION, array('editorial' => array(
    'enabled' => true, 'roles' => array(Dendrila_Simple_Edit_Plugin::ROLE => array('edit_pages', 'edit_articles')),
)));
update_option('elementor_cpt_support', array('page','post'));
add_post_type_support('post', 'elementor');
try {
    foreach (array('page' => 'draft', 'post' => 'publish') as $type => $status) {
        $id = wp_insert_post(array('post_type'=>$type, 'post_status'=>$status, 'post_title'=>'Document de test'), true);
        dse_elementor_assert(!is_wp_error($id) && $id, 'Fixture generated');
        $ids[] = $id;
        update_post_meta($id, '_elementor_edit_mode', 'builder');
        update_post_meta($id, '_elementor_data', wp_slash($raw));
        $post = get_post($id);
        dse_elementor_assert(Dendrila_Simple_Edit_Elementor::uses_layout($post), 'Recognized on both content types');
        dse_elementor_assert(Dendrila_Simple_Edit_Elementor::editable_document($post), 'Administrator has native Elementor access');

        ob_start();
        Dendrila_Simple_Edit_Post_Editor::render($type);
        $html = ob_get_clean();
        dse_elementor_assert(strpos($html, 'id="dendrila-simple-edit-item-' . $id . '"') !== false &&
            strpos($html, 'Ouvrir dans Elementor') !== false, 'Native and guided editing registered automatically');
        dse_elementor_assert(strpos($html, 'Texte lié') === false && strpos($html, 'Conserver ce widget') === false,
            'No raw HTML or dynamic tags offered as fields');
        dse_elementor_assert(preg_match('/name="dendrila_simple_edit_elementor\[([a-f0-9]{64})\]"[^>]*>Titre initial<\/textarea>/', $html, $field),
            'Find native heading field');
        $heading = $field[1];
        $field_ids = array(
            $heading => 'Titre retouché & validé',
            hash('sha256','/0/0/link') => 'https://example.test/nouveau',
            hash('sha256','/0/3/icon_list/0/text') => 'Ligne retouchée',
            hash('sha256','/0/4/paragraph') => 'Paragraphe retouché',
        );
        foreach (array('[dse.unexpected]', '&#91;dse.unexpected]', '#elementor%2daction%3aopen') as $malformed) {
            dse_elementor_assert(Dendrila_Simple_Edit_Elementor::changes($post, array($heading=>$malformed)) === false,
                'Reject instructions in guided fields');
        }
        dse_elementor_assert(Dendrila_Simple_Edit_Elementor::changes($post, array(str_repeat('b', 64)=>'Injected')) === false,
            'Reject an unknown field');
        $changes = Dendrila_Simple_Edit_Elementor::changes($post, $field_ids);
        dse_elementor_assert(is_array($changes) && count($changes['values']) === 4, 'Build safe Elementor field patch');

        $before = Dendrila_Simple_Edit_Elementor::fingerprint($post);
        if ($status === 'publish') {
            wp_set_current_user($delegate->ID);
            dse_elementor_assert(!current_user_can('edit_post', $id) &&
                !Dendrila_Simple_Edit_Elementor::editable_document($post), 'Delegation does not grant native editing');
            ob_start();
            Dendrila_Simple_Edit_Post_Editor::render($type);
            $delegated_html = ob_get_clean();
            dse_elementor_assert(strpos($delegated_html, 'id="dendrila-simple-edit-item-' . $id . '"') !== false &&
                strpos($delegated_html, 'envoyées pour validation') !== false && strpos($delegated_html, 'Ouvrir dans Elementor') === false,
                'Delegate sees the guided form and a review is required');
            dse_elementor_assert(Dendrila_Simple_Edit_Elementor::apply($post, $changes, 'Direct') === 'forbidden',
                'Direct application is forbidden to the delegate');
        }
        $queued = Dendrila_Simple_Edit_Approvals::submit($post, 'Document validé', '', null, null, null, $changes['values']);
        dse_elementor_assert($queued && get_post_meta($id, '_elementor_data', true) === $raw, 'Proposal leaves live data intact');
        $pending = get_post_meta($id, Dendrila_Simple_Edit_Approvals::PENDING, true);
        dse_elementor_assert($pending['origin'] === $before && $pending['elementor'] === $changes['values'], 'Queue captures exact patch');
        wp_set_current_user($admin->ID);

        update_post_meta($id, '_elementor_element_cache', 'stale');
        dse_elementor_assert(Dendrila_Simple_Edit_Elementor::apply($post, $changes, 'Document validé') === 'saved', 'Apply guided Elementor update');
        dse_elementor_assert(Dendrila_Simple_Edit_Elementor::apply($post, $changes, 'Stale') === 'conflict', 'Reject a stale editor');
        $saved = get_post($id);
        dse_elementor_assert($saved->post_status === $status && $saved->post_title === 'Document validé' &&
            strpos($saved->post_content, 'Titre retouché') !== false, 'WordPress title, fallback content and status are correct');
        dse_elementor_assert(get_post_meta($id, '_elementor_data', true) === $changes['after'] &&
            get_post_meta($id, '_elementor_element_cache', true) === '', 'Cache is cleared and Elementor reads the output');
        $native = \Elementor\Plugin::$instance->documents->get($id)->get_elements_data();
        dse_elementor_assert(html_entity_decode($native[0]['elements'][0]['settings']['title'], ENT_QUOTES, 'UTF-8') === 'Titre retouché & validé' &&
            $native[0]['elements'][0]['settings']['link']['is_external'] === 'on' &&
            $native[0]['elements'][0]['settings']['_margin'] === $widget['elements'][0]['settings']['_margin'],
            'Native widget keeps style and link behaviour');
        dse_elementor_assert(wp_json_encode($native[0]['elements'][1]) === wp_json_encode($widget['elements'][1]) &&
            strpos($changes['after'], '"unrecognized":{}') !== false && count($native[0]['elements']) === 6,
            'Unedited HTML and missing add-on widgets are preserved');
        $revisions = wp_get_post_revisions($id);
        $revision = reset($revisions);
        dse_elementor_assert($revision && get_post_meta($revision->ID, '_elementor_data', true) === $changes['after'],
            'Elementor layout is copied to the WordPress revision');
    }
} finally {
    foreach ($ids as $id) { wp_delete_post($id, true); }
    update_option('elementor_cpt_support', $option);
    update_option(Dendrila_Simple_Edit_Modules::OPTION, $modules);
}
echo "PASS Elementor: automatic pages and articles, native access, classic and atomic edits, layouts, reviews, revisions and conflict detection\n";
