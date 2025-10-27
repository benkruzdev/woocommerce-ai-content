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

        // Görsel alt metinlerini oluştur (Vision API)
        self::generate_image_alts($pid, $ctx, $has_api);
    }

    /**
     * Ürün görsellerini analiz edip alt metin oluşturur
     */
    private static function generate_image_alts($product_id, $ctx, $use_real_api = false) {
        // Vision özelliği devre dışıysa işlem yapma
        if (!get_option('wai_vision_enabled', '1')) {
            return;
        }

        $vision_context = [
            'title' => $ctx['title'],
            'categories' => $ctx['categories']
        ];

        // 1. Öne çıkan görsel
        $thumb_id = get_post_thumbnail_id($product_id);
        if ($thumb_id) {
            self::process_single_image($thumb_id, $vision_context, $use_real_api);
        }

        // 2. Galeri görselleri
        $product = wc_get_product($product_id);
        if ($product && method_exists($product, 'get_gallery_image_ids')) {
            $gallery_ids = $product->get_gallery_image_ids();
            if (is_array($gallery_ids)) {
                foreach ($gallery_ids as $gallery_id) {
                    self::process_single_image($gallery_id, $vision_context, $use_real_api);
                }
            }
        }
    }

    /**
     * Tek bir görsel için alt metin oluşturur
     */
    private static function process_single_image($attachment_id, $context, $use_real_api) {
        // Yeniden oluşturma ayarı kontrol et
        $regenerate = get_option('wai_vision_regenerate', '0');
        
        if (!$regenerate) {
            // Zaten AI ile oluşturulmuşsa atla
            $already_generated = get_post_meta($attachment_id, '_ai_alt_generated', true);
            $existing_alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
            
            if ($already_generated && $existing_alt) {
                return; // Zaten var, tekrar oluşturma
            }
        }

        if ($use_real_api) {
            // Gerçek Vision API kullan
            $alt = WAI_Models::vision_analyze($attachment_id, $context);
            
            if (is_wp_error($alt)) {
                error_log('WAI Vision Error for image #' . $attachment_id . ': ' . $alt->get_error_message());
                // Hata durumunda mock kullan
                $alt = WAI_Models::vision_alt_mock($attachment_id, $context['title']);
            }
        } else {
            // Mock kullan
            $alt = WAI_Models::vision_alt_mock($attachment_id, $context['title']);
        }

        if ($alt && !is_wp_error($alt)) {
            update_post_meta($attachment_id, '_wp_attachment_image_alt', wp_strip_all_tags($alt));
            update_post_meta($attachment_id, '_ai_alt_generated', 1);
            update_post_meta($attachment_id, '_ai_alt_date', time());
        }
    }
}
