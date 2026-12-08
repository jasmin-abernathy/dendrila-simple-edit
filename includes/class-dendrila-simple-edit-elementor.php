<?php
/** Guided editing of saved Elementor documents. */
if (!defined('ABSPATH')) { exit; }

final class Dendrila_Simple_Edit_Elementor
{
    const DATA = '_elementor_data';

    // Only controls with known editorial semantics are writable here. Native Elementor
    // remains available for design controls, dynamic content and third-party widgets.
    const WIDGETS = array(
        'heading' => array('title' => 'html', 'link' => 'link'),
        'text-editor' => array('editor' => 'html'),
        'button' => array('text' => 'text', 'link' => 'link'),
        'image' => array('image' => 'image', 'caption' => 'html', 'link' => 'link'),
        'image-box' => array('image' => 'image', 'title_text' => 'html', 'description_text' => 'html', 'link' => 'link'),
        'icon-box' => array('title_text' => 'html', 'description_text' => 'html', 'link' => 'link'),
        'icon' => array('link' => 'link'),
        'alert' => array('alert_title' => 'text', 'alert_description' => 'html'),
        'testimonial' => array('testimonial_content' => 'html', 'testimonial_name' => 'text', 'testimonial_job' => 'text', 'testimonial_image' => 'image'),
        'counter' => array('title' => 'text'),
        'progress' => array('title' => 'text', 'inner_text' => 'text'),
        'image-carousel' => array('caption' => 'text', 'link' => 'link'),
        'cta' => array('title' => 'html', 'description' => 'html', 'button' => 'text', 'link' => 'link'),
        'flip-box' => array('title_text_a' => 'html', 'description_text_a' => 'html', 'title_text_b' => 'html', 'description_text_b' => 'html', 'button_text' => 'text', 'link' => 'link'),
        'price-table' => array('heading' => 'text', 'sub_heading' => 'text', 'button_text' => 'text', 'link' => 'link'),
        'e-heading' => array('title' => 'atomic-html', 'link' => 'atomic-link'),
        'e-paragraph' => array('paragraph' => 'atomic-html', 'link' => 'atomic-link'),
        'e-button' => array('text' => 'atomic-html', 'link' => 'atomic-link'),
        'e-image' => array('image' => 'atomic-image', 'link' => 'atomic-link'),
    );
    const LISTS = array(
        'accordion' => array('tabs' => array('tab_title' => 'text', 'tab_content' => 'html')),
        'toggle' => array('tabs' => array('tab_title' => 'text', 'tab_content' => 'html')),
        'tabs' => array('tabs' => array('tab_title' => 'text', 'tab_content' => 'html')),
        'nested-accordion' => array('items' => array('item_title' => 'text')),
        'nested-tabs' => array('tabs' => array('tab_title' => 'text')),
        'icon-list' => array('icon_list' => array('text' => 'text', 'link' => 'link')),
        'social-icons' => array('social_icon_list' => array('link' => 'link')),
        'price-list' => array('price_list' => array('title' => 'text', 'item_description' => 'html', 'link' => 'link', 'image' => 'image')),
        'price-table' => array('features_list' => array('item_text' => 'text')),
        'form' => array('form_fields' => array('field_label' => 'text', 'placeholder' => 'text')),
    );

    public static function uses_layout($post)
    {
        if (!$post || !class_exists('Elementor\\Plugin', false) || !did_action('elementor/loaded') ||
            get_post_meta($post->ID, '_et_pb_use_builder', true) === 'on' ||
            get_post_meta($post->ID, '_elementor_edit_mode', true) !== 'builder') {
            return false;
        }
        $data = self::elements(self::raw($post->ID));
        return $data !== false && $data !== array();
    }

    private static function raw($id)
    {
        $raw = get_post_meta($id, self::DATA, true);
        return is_string($raw) ? $raw : '';
    }

    private static function elements($raw)
    {
        $data = json_decode($raw);
        return is_array($data) ? $data : false;
    }

    public static function fingerprint($post)
    {
        return hash('sha256', Dendrila_Simple_Edit_Post_Editor::fingerprint($post) . '|' . self::raw($post->ID));
    }

    public static function editable_document($post)
    {
        if (!self::uses_layout($post) || !current_user_can('edit_post', $post->ID)) { return null; }
        $document = \Elementor\Plugin::$instance->documents->get($post->ID);
        return $document && $document->is_editable_by_current_user() ? $document : null;
    }

    private static function fields(array $elements, $prefix = '')
    {
        $fields = array();
        foreach ($elements as $index => $node) {
            if (!is_object($node)) { continue; }
            $path = $prefix . '/' . $index;
            if (isset($node->elements) && is_array($node->elements)) {
                $fields += self::fields($node->elements, $path);
            }
            if (($node->elType ?? '') !== 'widget' || !isset($node->settings) ||
                (!is_object($node->settings) && $node->settings !== array()) ||
                !isset($node->widgetType) || !is_string($node->widgetType)) {
                continue;
            }

            $widget = $node->widgetType;
            $settings = is_object($node->settings) ? $node->settings : new stdClass();
            self::collect($fields, $settings, self::WIDGETS[$widget] ?? array(), $path, $widget, $node);
            foreach (self::LISTS[$widget] ?? array() as $key => $controls) {
                if (isset($settings->__dynamic__->$key) || isset($settings->__globals__->$key) ||
                    !isset($settings->$key) || !is_array($settings->$key)) { continue; }
                foreach ($settings->$key as $row => $values) {
                    if (is_object($values)) {
                        self::collect($fields, $values, $controls, $path . '/' . $key . '/' . $row, $widget, $node);
                    }
                }
            }
        }
        return $fields;
    }

    private static function collect(&$fields, $settings, $controls, $path, $widget, $node)
    {
        foreach ($controls as $key => $type) {
            if (isset($settings->__dynamic__->$key) || isset($settings->__globals__->$key)) { continue; }
            $value = $settings->$key ?? null;
            $owner = $settings;
            $property = $key;
            $new_control = null;
            if ($value === null && $type === 'atomic-html') {
                $value = $new_control = (object) array('$$type' => 'escaped-html', 'value' => '');
            }
            if ($type === 'atomic-html') {
                if (!is_object($value) || !in_array($value->{'$$type'} ?? '', array('escaped-html', 'html-v3', 'string'), true)) { continue; }
                $owner = $value;
                $property = 'value';
            } elseif ($type === 'atomic-image') {
                if (!is_object($value) || ($value->{'$$type'} ?? '') !== 'image') { continue; }
                $owner = $value->value->src ?? null;
                if (!is_object($owner) || ($owner->{'$$type'} ?? '') !== 'image-src') { continue; }
                $property = 'value';
            } elseif ($type === 'atomic-link') {
                if (!is_object($value) || ($value->{'$$type'} ?? '') !== 'link') { continue; }
                $owner = $value->value->destination ?? null;
                if (!is_object($owner) || ($owner->{'$$type'} ?? '') !== 'url') { continue; }
                $property = 'value';
                $type = 'url';
            } elseif ($type === 'link') {
                if (!is_object($value)) { continue; }
                $owner = $value;
                $property = 'url';
                $type = 'url';
            }

            $value = $owner->$property ?? ($type === 'html' || $type === 'text' ? '' : null);
            if ($type === 'atomic-image') {
                if (!is_object($value)) { continue; }
                $value = (string) ($value->id->value ?? '');
            } elseif ($type === 'image') {
                if (!is_object($value) || !isset($value->url)) { continue; }
                $value = (string) ($value->id ?? '');
                if ($value === '0') { $value = ''; }
            }

            if (!is_string($value) || strlen($value) > 20000 || self::contains_instruction($value)) { continue; }
            $display = $value;
            $paragraph = array();
            if ($type === 'html' && preg_match('~^(\s*<p(?:\s+[^<>]*)?>)([^<>]*)(</p>\s*)$~is', $value, $match)) {
                $display = html_entity_decode($match[2], ENT_QUOTES, 'UTF-8');
                $paragraph = array($match[1], $match[3]);
            }
            $id = hash('sha256', $path . '/' . $key);
            $fields[$id] = compact('widget', 'key', 'type', 'owner', 'property', 'value', 'node', 'settings', 'new_control', 'display', 'paragraph');
        }
    }

    private static function contains_instruction($value)
    {
        // Keep shortcodes and builder actions/dynamic references out of delegated input.
        $decoded = rawurldecode(html_entity_decode($value, ENT_QUOTES, 'UTF-8'));
        return preg_match('~\[/?[^<>&/\[\]\x00-\x20=]+(?=[\s\]/])|\{\{|elementor-action:~i', $decoded) === 1;
    }

    private static function clean($value, $field)
    {
        $type = $field['type'];
        if ($type === 'image' || $type === 'atomic-image') {
            // Access was checked when proposing the change; the approval stage checks
            // the reviewer independently before applying it.
            $id = ctype_digit($value) ? (int) $value : 0;
            return $id && Dendrila_Simple_Edit_Media::allowed_image($id) && wp_get_attachment_url($id) ? (string) $id : null;
        }
        if ($type === 'url') {
            $value = trim($value);
            if ($value === '') { return ''; }
            if (!preg_match('~^(https?://|mailto:|tel:|/(?!/)|\#)~i', $value)) { return null; }
            return esc_url_raw($value, array('http','https','mailto','tel')) ?: null;
        }
        if ($type === 'atomic-html') {
            $schema = 'Elementor\\Modules\\AtomicWidgets\\PropTypes\\Escaped_Html_Prop_Type';
            $tags = is_callable(array($schema, 'get_allowed_html_tags_for_prop')) ?
                $schema::get_allowed_html_tags_for_prop($field['widget'], $field['key']) : array();
            return wp_kses($value, $tags ?: array());
        }
        return $type === 'html' ? wp_kses_post($value) : sanitize_text_field($value);
    }

    /** Validate submitted values against the layout, then build a fresh layout. */
    public static function changes($post, $values)
    {
        if (!self::uses_layout($post) || !is_array($values) || count($values) > 800) { return false; }
        $raw = self::raw($post->ID);
        $data = self::elements($raw);
        if ($data === false) { return false; }
        $fields = self::fields($data);
        $changes = array();
        foreach ($values as $id => $value) {
            if (!isset($fields[$id]) || !is_string($value) || strlen($value) > 20000) { return false; }
            $field = $fields[$id];
            // Form submissions normalize textarea line breaks to CRLF.
            $value = str_replace("\r\n", "\n", $value);
            if ($value === str_replace("\r\n", "\n", $field['display'])) { continue; }
            $input = $value;
            if ($field['paragraph']) {
                $value = $field['paragraph'][0] . esc_html($value) . $field['paragraph'][1];
            }
            $value = self::clean($value, $field);
            if ($value === null || self::contains_instruction($value)) { return false; }
            if ($value === $field['value']) { continue; }

            if ($field['node']->settings === array()) { $field['node']->settings = $field['settings']; }
            if ($field['new_control'] !== null) { $field['settings']->{$field['key']} = $field['new_control']; }
            $property = $field['property'];
            if ($field['type'] === 'atomic-image') {
                $src = $field['owner']->$property;
                $src->id = (object) array('$$type' => 'image-attachment-id', 'value' => (int) $value);
                unset($src->url, $src->alt);
            } elseif ($field['type'] === 'image') {
                $field['owner']->$property->id = (int) $value;
                $field['owner']->$property->url = wp_get_attachment_url((int) $value);
            } else {
                $field['owner']->$property = $value;
            }
            $changes[$id] = $field['paragraph'] ? $input : $value;
        }
        $json = $changes ? wp_json_encode($data) : $raw;
        return is_string($json) ? array('before' => $raw, 'after' => $json, 'values' => $changes) : false;
    }

    public static function apply($post, $changes, $title)
    {
        $document = self::editable_document($post);
        if (!$document) { return 'forbidden'; }
        if (!$changes['values'] && $title === $post->post_title) { return 'unchanged'; }
        require_once ABSPATH . 'wp-admin/includes/post.php';
        if (wp_check_post_lock($post->ID) || self::raw($post->ID) !== $changes['before']) { return 'conflict'; }

        // Patch just the selected controls. A full Elementor document save can
        // normalize or drop unrelated controls and widgets that are unavailable.
        if ($changes['values'] && !update_post_meta($post->ID, self::DATA, wp_slash($changes['after']), $changes['before'])) {
            return 'conflict';
        }

        $revision_changed = static function ($changed, $revision, $candidate) use ($post) {
            return $changed || (int) $candidate->ID === (int) $post->ID;
        };
        $update = array('ID' => $post->ID, 'post_title' => wp_slash($title));
        if ($changes['values']) { add_filter('wp_save_post_revision_post_has_changed', $revision_changed, 10, 3); }
        try {
            if ($changes['values']) {
                $elementor = \Elementor\Plugin::$instance;
                $dynamic = $elementor->dynamic_tags;
                $mode = $dynamic->get_parsing_mode();
                $dynamic->set_parsing_mode(\Elementor\Core\DynamicTags\Manager::MODE_REMOVE);
                try {
                    $update['post_content'] = wp_slash($elementor->db->get_plain_text($post->ID));
                } finally {
                    $dynamic->set_parsing_mode($mode);
                }
            }
            $saved = wp_update_post($update, true);
        } catch (\Throwable $error) {
            $saved = false;
        } finally {
            remove_filter('wp_save_post_revision_post_has_changed', $revision_changed, 10);
        }
        if (!$saved || is_wp_error($saved)) {
            if ($changes['values']) { update_post_meta($post->ID, self::DATA, wp_slash($changes['before']), $changes['after']); }
            return 'error';
        }
        $document->delete_meta(\Elementor\Core\Base\Document::CACHE_META_KEY);
        \Elementor\Core\Files\CSS\Post::create($post->ID)->delete();
        update_post_meta($post->ID, '_dendrila_simple_edit_last_edit', time());
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Notify integrations using Elementor's existing save hook.
        do_action('elementor/editor/after_save', $post->ID, json_decode($changes['after'], true));
        return 'saved';
    }

    public static function render($post)
    {
        $document = self::editable_document($post);
        $review = Dendrila_Simple_Edit_Approvals::required($post->post_type) && !current_user_can('manage_options');
        if ($post->post_status === 'publish') {
            echo '<p><a href="' . esc_url(get_permalink($post)) . '">Voir sur le site</a></p>';
        }
        if ($document && !$review && !Dendrila_Simple_Edit_Admin_Access::is_restricted_user()) {
            echo '<p><a class="button" href="' . esc_url($document->get_edit_url()) . '">Ouvrir dans Elementor</a></p>';
        }
        $fields = self::fields(self::elements(self::raw($post->ID)) ?: array());
        if ($review || !$document) {
            echo '<p>Vos modifications seront envoyées pour validation.</p>';
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="dendrila_simple_edit_elementor_save">';
        echo '<input type="hidden" name="dendrila_simple_edit_paged_id" value="' . (int) $post->ID . '">';
        echo '<input type="hidden" name="dendrila_simple_edit_paged_version" value="' . esc_attr(self::fingerprint($post)) . '">';
        echo '<div class="dendrila-simple-edit-field"><label>Titre WordPress ' .
            '<input type="text" name="dendrila_simple_edit_paged_title" maxlength="180" required value="' .
            esc_attr($post->post_title) . '"></label></div>';
        wp_nonce_field('dendrila_simple_edit_elementor_save_' . $post->ID);
        if ($fields) { echo '<fieldset class="dendrila-simple-edit-gutenberg-text"><legend>Contenus Elementor</legend>'; }
        foreach ($fields as $id => $field) {
            $name = 'dendrila_simple_edit_elementor[' . $id . ']';
            $label = self::label($field);
            if ($field['type'] === 'image' || $field['type'] === 'atomic-image') {
                $control_id = 'dse-elementor-' . $post->ID . '-' . $id;
                echo '<div class="dendrila-simple-edit-field"><label for="' . esc_attr($control_id) . '">' . esc_html($label) . '</label>';
                Dendrila_Simple_Edit_Media::render_picker($id, $field['value'], $control_id, $name, false);
                echo '</div>';
                continue;
            }
            echo '<div class="dendrila-simple-edit-field"><label>' . esc_html($label);
            if ($field['type'] === 'html' || $field['type'] === 'atomic-html') {
                echo '<textarea name="' . esc_attr($name) . '" rows="3" maxlength="20000">' . esc_textarea($field['display']) . '</textarea>';
            } else {
                echo '<input type="text" name="' . esc_attr($name) . '" value="' . esc_attr($field['value']) . '">';
            }
            echo '</label></div>';
        }
        if ($fields) { echo '</fieldset>'; }
        echo '<p><button type="submit" class="button button-primary">Enregistrer les modifications</button></p></form>';
    }

    private static function label($field)
    {
        $labels = array('title'=>'Titre', 'title_text'=>'Titre', 'text'=>'Texte', 'editor'=>'Texte', 'paragraph'=>'Paragraphe',
            'link'=>'Destination du lien', 'caption'=>'Légende', 'image'=>'Image',
            'tab_title'=>'Titre de l’onglet', 'tab_content'=>'Contenu de l’onglet', 'item_title'=>'Titre', 'field_label'=>'Libellé du champ',
            'placeholder'=>'Texte indicatif');
        $widget = \Elementor\Plugin::$instance->widgets_manager->get_widget_types($field['widget']);
        $name = $widget ? $widget->get_title() : ucfirst(str_replace('-', ' ', $field['widget']));
        return ($labels[$field['key']] ?? ucfirst(str_replace('_', ' ', $field['key']))) . ' · ' . $name;
    }

    public static function describe_changes($post, $values)
    {
        $data = self::elements(self::raw($post->ID)) ?: array();
        $fields = self::fields($data);
        $out = array();
        foreach ($values as $id => $value) {
            if (!isset($fields[$id])) { continue; }
            $field = $fields[$id];
            $out[] = array('label' => self::label($field), 'before' => $field['display'], 'after' => $value);
        }
        return $out;
    }
}
