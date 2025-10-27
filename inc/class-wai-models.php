<?php
if (!defined('ABSPATH')) exit;

class WAI_Models {

    private static function endpoint() {
        return 'https://api.openai.com/v1/chat/completions';
    }

    /**
     * $messages: Chat messages (system/user/assistant)
     * $args: ['model' => 'gpt-4o-mini', 'temperature' => 0.7]
     */
    public static function complete_json($messages, $args = []) {
        $api_key = trim(get_option('wai_api_key', ''));
        if (!$api_key) return new WP_Error('wai_no_api', 'API anahtarı eksik');

        $model = $args['model'] ?? 'gpt-4o-mini';
        $temperature = isset($args['temperature']) ? floatval($args['temperature']) : 0.7;

        // Structured outputs (JSON schema) -> garantili JSON
        $response_format = [
            'type' => 'json_schema',
            'json_schema' => [
                'name' => 'product_content',
                'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'long_description'  => ['type' => 'string'],
                        'short_description' => ['type' => 'string'],
                        'meta_title'        => ['type' => 'string'],
                        'tags'              => ['type' => 'array', 'items' => ['type' => 'string']]
                    ],
                    'required' => ['long_description','short_description','meta_title','tags'],
                    'additionalProperties' => false
                ],
                'strict' => true
            ]
        ];

        $body = [
            'model' => $model,
            'messages' => $messages,
            'temperature' => $temperature,
            'response_format' => $response_format
        ];

        $resp = wp_remote_post(self::endpoint(), [
            'timeout' => 45,
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json'
            ],
            'body' => wp_json_encode($body),
        ]);

        if (is_wp_error($resp)) return $resp;

        $code = wp_remote_retrieve_response_code($resp);
        $data = json_decode(wp_remote_retrieve_body($resp), true);

        if ($code < 200 || $code >= 300) {
            $msg = $data['error']['message'] ?? 'OpenAI API hatası';
            return new WP_Error('wai_api_error', $msg, ['status' => $code, 'data' => $data]);
        }

        $raw = $data['choices'][0]['message']['content'] ?? '';
        $json = json_decode($raw, true);
        if (!is_array($json)) return new WP_Error('wai_json_parse', 'Model geçerli JSON döndürmedi.');

        return [
            'long_description'  => $json['long_description'] ?? '',
            'short_description' => $json['short_description'] ?? '',
            'meta_title'        => $json['meta_title'] ?? '',
            'tags'              => is_array($json['tags'] ?? null) ? $json['tags'] : [],
        ];
    }

    // MOCK (gerekirse dursun)
    public static function complete_json_mock($messages) {
        return [
            'long_description' => 'Bu ürün, günlük kullanım için ideal, hafif ve dayanıklı yapısıyla öne çıkar. Modern tasarımı ve ergonomik detaylarıyla konfor sunar. Bakımı kolaydır, uzun süreli kullanımda performansını korur.',
            'meta_title' => 'Modern ve Dayanıklı Ürün – Konforlu Kullanım',
            'tags' => ['konfor', 'modern', 'dayanıklı', 'gunluk-kullanim'],
            'short_description' => 'Hafif, dayanıklı ve modern tasarım.'
        ];
    }

    public static function vision_alt_mock($attachment_id, $fallback_title = '') {
        $title = get_the_title($attachment_id);
        if (!$title && $fallback_title) $title = $fallback_title;
        return $title ? ($title . ' ürün görseli, yüksek kalite fotoğraf') : 'Ürün görseli';
    }
}
