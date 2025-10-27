<?php
if (!defined('ABSPATH')) exit;

class WAI_REST {
    public static function init() {
        add_action('rest_api_init', function () {
            register_rest_route('wc-ai/v1', '/test', [
                'methods'  => 'POST',
                'permission_callback' => function(){
                    // Test için geniş izin verebiliriz (istersen sıkılaştır: current_user_can('manage_woocommerce'))
                    return is_user_logged_in();
                },
                'callback' => [__CLASS__, 'test']
            ]);

            register_rest_route('wc-ai/v1', '/generate/(?P<pid>\d+)', [
                'methods'  => 'POST',
                'permission_callback' => function(){
                    return current_user_can('manage_woocommerce');
                },
                'callback' => [__CLASS__, 'generate']
            ]);

            // Kuyruğa alma endpointi (explicit)
            register_rest_route('wc-ai/v1', '/queue/(?P<pid>\d+)', [
                'methods'  => 'POST',
                'permission_callback' => function(){
                    return current_user_can('manage_woocommerce');
                },
                'callback' => [__CLASS__, 'queue']
            ]);
        });
    }

    public static function test($req) {
        // Her zaman JSON üret
        return rest_ensure_response(['ok' => true, 'version' => WAI_PLUGIN_VER]);
    }

    public static function generate($req) {
        $pid = (int)$req['pid'];
        // Geriye dönük uyumluluk: doğrudan tetikleme
        do_action('wai_generate_for_product', ['product_id' => $pid]);
        return rest_ensure_response(['queued' => $pid, 'mode' => 'immediate']);
    }

    public static function queue($req) {
        $pid = (int)$req['pid'];
        if (class_exists('WAI_Jobs') && method_exists('WAI_Jobs', 'schedule_for_product')) {
            $ok = WAI_Jobs::schedule_for_product($pid);
            return rest_ensure_response(['queued' => $pid, 'scheduled' => (bool)$ok]);
        }
        // Düşüş: doğrudan tetikle
        do_action('wai_generate_for_product', ['product_id' => $pid]);
        return rest_ensure_response(['queued' => $pid, 'scheduled' => false]);
    }
}
