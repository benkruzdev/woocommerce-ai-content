<?php
if (!defined('ABSPATH')) exit;

class WAI_Jobs {
    public static function init() {
        add_action('wai_generate_for_product', [__CLASS__, 'generate_for_product']);
    }

    /** Bir ürünü WP-Cron ile kuyruğa al */
    public static function schedule_for_product($product_id) {
        $pid = (int) $product_id;
        if ($pid <= 0) return false;
        $args = ['product_id' => $pid];
        if (!wp_next_scheduled('wai_generate_for_product', [$args])) {
            $delay = time() + wp_rand(5, 20);
            return (bool) wp_schedule_single_event($delay, 'wai_generate_for_product', [$args]);
        }
        return false;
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
        $model = get_option('wai_model', 'gpt-4o-mini');
        $temperature = floatval(get_option('wai_temperature', 0.7));
        $result = $has_api
            ? WAI_Models::complete_json($messages, ['model' => $model, 'temperature' => $temperature])
            : WAI_Models::complete_json_mock($messages);

        if (is_wp_error($result)) {
            error_log('WAI ERROR: ' . $result->get_error_message());
            return;
        }

        $long  = $result['long_description']  ?? '';
        $short = $result['short_description'] ?? '';
        $meta  = $result['meta_title']        ?? '';
        $tags  = (isset($result['tags']) && is_array($result['tags'])) ? $result['tags'] : [];

        // Alan üretim tercihleri
        $do_long  = (bool) get_option('wai_generate_long', 1);
        $do_short = (bool) get_option('wai_generate_short', 1);
        $do_meta  = (bool) get_option('wai_generate_meta', 1);
        $do_tags  = (bool) get_option('wai_generate_tags', 1);
        $do_alt   = (bool) get_option('wai_generate_alt', 1);

        $update = ['ID' => $pid];
        $has_update = false;
        if ($do_long && $long) {
            $update['post_content'] = wp_kses_post($long);
            $has_update = true;
        }
        if ($do_short && $short) {
            $update['post_excerpt'] = sanitize_text_field($short);
            $has_update = true;
        }
        if ($has_update) {
            wp_update_post($update);
        }

        if ($do_meta && $meta) update_post_meta($pid, '_ai_meta_title', sanitize_text_field($meta));
        if ($do_tags && $tags) wp_set_post_terms($pid, array_map('sanitize_text_field', $tags), 'product_tag', true);
        update_post_meta($pid, '_ai_last_run', time());

        // Öne çıkan görsel alt metni (mock)
        if ($do_alt) {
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
}
