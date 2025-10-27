<?php
if (!defined('ABSPATH')) exit;

class WAI_Jobs {
    public static function init() {
        add_action('wai_generate_for_product', [__CLASS__, 'generate_for_product']);
    }

    private static function product_context($product_id) {
        $product = wc_get_product($product_id);
        $title = $product ? $product->get_name() : '';
        $sku   = $product ? ($product->get_sku() ?: 'YOK') : 'YOK';
        $cats  = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'names']);
        $attrs_text = [];

        if ($product && $product->get_attributes()) {
            foreach ($product->get_attributes() as $code => $attr) {
                if (is_a($attr, 'WC_Product_Attribute')) {
                    $name = wc_attribute_label($attr->get_name());
                    $vals = [];
                    foreach ($attr->get_terms() as $term) { $vals[] = $term->name; }
                    $attrs_text[] = $name . ': ' . implode('/', $vals);
                }
            }
        }
        if ($product && $product->get_price()) {
            $attrs_text[] = 'Fiyat: ' . $product->get_price();
        }

        return [
            'title' => $title,
            'sku'   => $sku,
            'categories' => is_array($cats) ? $cats : [],
            'attributes_text' => implode(' | ', $attrs_text),
            'bullets' => '',
            'lang' => get_option('wai_lang', 'tr-TR'),
            'tone' => get_option('wai_tone', 'samimi'),
        ];
    }

    public static function generate_for_product($args) {
        $pid = isset($args['product_id']) ? (int)$args['product_id'] : 0;
        if (!$pid || !function_exists('wc_get_product')) return;

        $ctx = self::product_context($pid);
        $messages = WAI_Prompts::product_prompt($ctx);

        $has_api = trim(get_option('wai_api_key', '')) !== '';
        $result = $has_api
            ? WAI_Models::complete_json($messages, ['temperature' => 0.8]) // GERÇEK ÇAĞRI
            : WAI_Models::complete_json_mock($messages);                    // MOCK

        if (is_wp_error($result)) {
            error_log('WAI ERROR: ' . $result->get_error_message());
            return;
        }

        $long  = $result['long_description']  ?? '';
        $short = $result['short_description'] ?? '';
        $meta  = $result['meta_title']        ?? '';
        $tags  = (isset($result['tags']) && is_array($result['tags'])) ? $result['tags'] : [];

        if ($long || $short) {
            wp_update_post([
                'ID'           => $pid,
                'post_content' => wp_kses_post($long),
                'post_excerpt' => sanitize_text_field($short)
            ]);
        }
        if ($meta) update_post_meta($pid, '_ai_meta_title', sanitize_text_field($meta));
        if ($tags) wp_set_post_terms($pid, array_map('sanitize_text_field', $tags), 'product_tag', true);
        update_post_meta($pid, '_ai_last_run', time());

        // Öne çıkan görsel alt metni (mock)
        $thumb_id = get_post_thumbnail_id($pid);
        if ($thumb_id) {
            $alt = WAI_Models::vision_alt_mock($thumb_id, $ctx['title']);
            if ($alt) {
                update_post_meta($thumb_id, '_wp_attachment_image_alt', wp_strip_all_tags($alt));
                update_post_meta($thumb_id, '_ai_alt_generated', 1);
            }
        }
    }
}
