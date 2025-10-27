<?php
if (!defined('ABSPATH')) exit;

class WAI_Admin {
    public static function init() {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_init', [__CLASS__, 'settings']);

        // Hızlı eylemler
        add_action('admin_post_wai_generate_single', [__CLASS__, 'single_generate']);
        add_filter('post_row_actions', [__CLASS__, 'row_action'], 10, 2);

        // Toplu işlem
        add_filter('bulk_actions-edit-product', [__CLASS__, 'bulk_action']);
        add_filter('handle_bulk_actions-edit-product', [__CLASS__, 'handle_bulk'], 10, 3);

        // Bildirim
        add_action('admin_notices', [__CLASS__, 'notices']);

        // Test için AJAX yedeği (REST çalışmazsa devreye girer)
        add_action('wp_ajax_wai_test', [__CLASS__, 'ajax_test']);
    }

    /** Sol menü */
    public static function menu() {
        add_menu_page(
            __('Woo AI', 'wai'),
            __('Woo AI', 'wai'),
            'manage_woocommerce',
            'wai',
            [__CLASS__, 'render'],
            'dashicons-art',
            58
        );
    }

    /** Ayar alanları */
    public static function settings() {
        register_setting('wai', 'wai_api_key');
        register_setting('wai', 'wai_lang', ['default' => 'tr-TR']);
        register_setting('wai', 'wai_tone', ['default' => 'samimi']);
        register_setting('wai', 'wai_vision_enabled', ['default' => '1']);
        register_setting('wai', 'wai_vision_regenerate', ['default' => '0']);

        add_settings_section('wai_main', __('Genel Ayarlar', 'wai'), function () {
            echo '<p>' . esc_html__('OpenAI anahtarınızı girin ve varsayılan dil/tonu seçin.', 'wai') . '</p>';
        }, 'wai');

        add_settings_field('wai_api_key', 'OpenAI API Key', function () {
            $v = get_option('wai_api_key', '');
            echo '<input type="password" name="wai_api_key" value="' . esc_attr($v) . '" class="regular-text" placeholder="sk-..." />';
        }, 'wai', 'wai_main');

        add_settings_field('wai_lang', __('Dil', 'wai'), function () {
            $v = get_option('wai_lang', 'tr-TR');
            echo '<select name="wai_lang">
                <option value="tr-TR"' . selected($v, 'tr-TR', false) . '>Türkçe</option>
                <option value="en-US"' . selected($v, 'en-US', false) . '>English</option>
            </select>';
        }, 'wai', 'wai_main');

        add_settings_field('wai_tone', __('Ton', 'wai'), function () {
            $v = get_option('wai_tone', 'samimi');
            echo '<select name="wai_tone">
                <option value="samimi"' . selected($v, 'samimi', false) . '>Samimi</option>
                <option value="resmi"' . selected($v, 'resmi', false) . '>Resmî</option>
                <option value="teknik"' . selected($v, 'teknik', false) . '>Teknik</option>
            </select>';
        }, 'wai', 'wai_main');

        // Vision ayarları bölümü
        add_settings_section('wai_vision', __('Görsel Analizi Ayarları', 'wai'), function () {
            echo '<p>' . esc_html__('OpenAI Vision API ile ürün görsellerini analiz edip alt metin (alt text) oluşturur.', 'wai') . '</p>';
        }, 'wai');

        add_settings_field('wai_vision_enabled', __('Görsel Analizi', 'wai'), function () {
            $v = get_option('wai_vision_enabled', '1');
            echo '<label><input type="checkbox" name="wai_vision_enabled" value="1" ' . checked($v, '1', false) . ' /> ' .
                 esc_html__('Ürün görselleri için otomatik alt metin oluştur', 'wai') . '</label>';
            echo '<p class="description">' . 
                 esc_html__('Hem öne çıkan görseli hem de galeri görsellerini analiz eder.', 'wai') . 
                 '</p>';
        }, 'wai', 'wai_vision');

        add_settings_field('wai_vision_regenerate', __('Mevcut Alt Metinler', 'wai'), function () {
            $v = get_option('wai_vision_regenerate', '0');
            echo '<label><input type="checkbox" name="wai_vision_regenerate" value="1" ' . checked($v, '1', false) . ' /> ' .
                 esc_html__('Mevcut alt metinleri yeniden oluştur', 'wai') . '</label>';
            echo '<p class="description">' . 
                 esc_html__('İşaretlenirse, zaten alt metni olan görseller için de yeniden analiz yapar.', 'wai') . 
                 '</p>';
        }, 'wai', 'wai_vision');
    }

    /** Ayar sayfası + Hızlı Test */
    public static function render() {
        ?>
        <div class="wrap">
            <h1>Woo AI Ayarları</h1>
            <form method="post" action="options.php">
                <?php settings_fields('wai'); do_settings_sections('wai'); submit_button(); ?>
            </form>

            <hr />
            <h2>Hızlı Test</h2>
            <p>REST ve izinleri kontrol etmek için butona tıklayın.</p>
            <form id="wai-test-form">
                <button class="button button-primary" id="wai-test-btn" type="button">Test İsteği Gönder</button>
                <span id="wai-test-result" style="margin-left:8px;"></span>
            </form>
        </div>

        <script>
        (function(){
          const btn = document.getElementById('wai-test-btn');
          const out = document.getElementById('wai-test-result');
          const restUrl = '<?php echo esc_url( rest_url('wc-ai/v1/test') ); ?>';
          const nonce = '<?php echo wp_create_nonce('wp_rest'); ?>';

          async function tryRest() {
            const resp = await fetch(restUrl, {
              method: 'POST',
              headers: {
                'X-WP-Nonce': nonce,
                'Content-Type': 'application/json'
              }
            });
            const ct = resp.headers.get('content-type') || '';
            if (ct.includes('application/json')) {
              const data = await resp.json();
              if (resp.ok && data && data.ok) return data;
              throw new Error('REST JSON hata: ' + (data && (data.message || JSON.stringify(data)) || 'bilinmiyor'));
            } else {
              const text = await resp.text();
              throw new Error(`REST yanıtı JSON değil (HTTP ${resp.status} ${resp.statusText}): ` + text.slice(0,200));
            }
          }

          async function tryAjaxFallback() {
            const ajaxUrl = '<?php echo admin_url('admin-ajax.php'); ?>';
            const resp = await fetch(ajaxUrl, {
              method: 'POST',
              headers: {'Content-Type': 'application/x-www-form-urlencoded'},
              body: 'action=wai_test&_ajax_nonce=<?php echo wp_create_nonce('wai_ajax'); ?>'
            });
            const ct = resp.headers.get('content-type') || '';
            if (ct.includes('application/json')) {
              const data = await resp.json();
              if (resp.ok && data && data.ok) return data;
              throw new Error('AJAX JSON hata: ' + (data && (data.message || JSON.stringify(data)) || 'bilinmiyor'));
            } else {
              const text = await resp.text();
              throw new Error(`AJAX yanıtı JSON değil (HTTP ${resp.status} ${resp.statusText}): ` + text.slice(0,200));
            }
          }

          btn && btn.addEventListener('click', async () => {
            out.textContent = 'Çalışıyor...';
            try {
              const data = await tryRest();
              out.textContent = 'Başarılı ✅ (REST) v' + (data.version || '');
            } catch(e1) {
              try {
                const data2 = await tryAjaxFallback();
                out.textContent = 'Başarılı ✅ (AJAX) v' + (data2.version || '');
              } catch(e2) {
                out.textContent = 'Hata ❌: ' + (e1.message || e1);
              }
            }
          });
        })();
        </script>
        <?php
    }

    /** Üst bildirim */
    public static function notices() {
        if (!empty($_GET['wai_generated'])) {
            $c = intval($_GET['wai_generated']);
            echo '<div class="notice notice-success is-dismissible"><p>' .
                 sprintf(esc_html__('%d ürün için AI işlemi tamamlandı.', 'wai'), $c) .
                 '</p></div>';
        }
    }

    /** Toplu işlem menüsüne ekle */
    public static function bulk_action($actions) {
        $actions['wai_generate'] = __('AI ile Açıklama Oluştur', 'wai');
        return $actions;
    }

    /** Toplu işlem işleyici (senkron prototip) */
    public static function handle_bulk($redirect, $doaction, $post_ids) {
        if ($doaction !== 'wai_generate') return $redirect;
        if (!current_user_can('manage_woocommerce')) return $redirect;

        foreach ($post_ids as $pid) {
            do_action('wai_generate_for_product', ['product_id' => (int)$pid]);
        }
        return add_query_arg(['wai_generated' => count($post_ids)], $redirect);
    }

    /** Satır içi hızlı eylem linki */
    public static function row_action($actions, $post) {
        if ($post->post_type !== 'product' || !current_user_can('manage_woocommerce')) return $actions;
        $url = wp_nonce_url(
            admin_url('admin-post.php?action=wai_generate_single&pid=' . $post->ID),
            'wai_generate_single_' . $post->ID
        );
        $actions['wai_generate_single'] = '<a href="'.$url.'">' . esc_html__('AI ile oluştur (prototip)', 'wai') . '</a>';
        return $actions;
    }

    /** Tek ürün için hızlı eylem işleyici */
    public static function single_generate() {
        if (!current_user_can('manage_woocommerce')) wp_die('Yetersiz izin.');
        $pid = isset($_GET['pid']) ? intval($_GET['pid']) : 0;
        if (!$pid || !wp_verify_nonce($_GET['_wpnonce'] ?? '', 'wai_generate_single_' . $pid)) wp_die('Geçersiz istek.');
        do_action('wai_generate_for_product', ['product_id' => $pid]);
        wp_safe_redirect(add_query_arg(['wai_generated' => 1], admin_url('edit.php?post_type=product')));
        exit;
    }

    /** REST düşerse AJAX fallback */
    public static function ajax_test() {
        check_ajax_referer('wai_ajax');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Not logged in'], 401);
        }
        wp_send_json_success(['ok' => true, 'version' => (defined('WAI_PLUGIN_VER') ? WAI_PLUGIN_VER : 'dev')]);
    }
}
