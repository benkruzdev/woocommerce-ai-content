<?php
/**
 * Plugin Name: Woo AI Product Content
 * Description: WooCommerce ürün açıklaması, meta ve alt metinleri yapay zekâ ile üretir. (Gerçek OpenAI entegrasyonlu)
 * Version: 0.1.3
 * Author: Ruzgar
 * Requires PHP: 8.1
 * Requires at least: 6.0
 * License: GPLv2 or later
 * Text Domain: wai
 */

if (!defined('ABSPATH')) exit;

define('WAI_PLUGIN_VER', '0.1.3');
define('WAI_SLUG', 'woo-ai-product-content');
define('WAI_PATH', plugin_dir_path(__FILE__)); // .../woocommerce-ai-content/
define('WAI_URL', plugin_dir_url(__FILE__));

add_action('plugins_loaded', function () {
    $files = [
        WAI_PATH . 'inc/class-wai-admin.php',
        WAI_PATH . 'inc/class-wai-rest.php',
        WAI_PATH . 'inc/class-wai-prompts.php',
        WAI_PATH . 'inc/class-wai-models.php',
        WAI_PATH . 'inc/class-wai-jobs.php',
    ];

    $missing = [];
    foreach ($files as $f) {
        if (file_exists($f)) {
            require_once $f;
        } else {
            $missing[] = $f;
        }
    }

    if (!empty($missing)) {
        add_action('admin_notices', function() use ($missing) {
            echo '<div class="notice notice-error"><p><strong>Woo AI Product Content</strong>: Eksik dosyalar:<br><code>'
                 . esc_html(implode(', ', $missing)) . '</code></p></div>';
        });
        return;
    }

    if (!class_exists('WAI_Admin') || !class_exists('WAI_REST') || !class_exists('WAI_Jobs')) {
        add_action('admin_notices', function() {
            echo '<div class="notice notice-error"><p><strong>Woo AI Product Content</strong>: Sınıflar yüklenemedi. Dosya adlarını ve sınıf adlarını kontrol edin.</p></div>';
        });
        return;
    }

    // Her şey yolundaysa init et
    WAI_Admin::init();
    WAI_REST::init();
    WAI_Jobs::init();
}, 1); // düşük öncelik -> dosyalar kesin yüklensin
