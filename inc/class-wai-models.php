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

    /**
     * Gerçek Vision API ile görsel analizi
     * @param int $attachment_id WordPress media ID
     * @param array $context Ürün bilgileri (title, categories vb)
     * @return string|WP_Error Alt metin veya hata
     */
    public static function vision_analyze($attachment_id, $context = []) {
        $api_key = trim(get_option('wai_api_key', ''));
        if (!$api_key) return new WP_Error('wai_no_api', 'API anahtarı eksik');

        // Görsel URL'ini al
        $image_url = wp_get_attachment_image_url($attachment_id, 'large');
        if (!$image_url) {
            return new WP_Error('wai_no_image', 'Görsel bulunamadı');
        }

        // Prompt hazırla
        $product_title = $context['title'] ?? '';
        $categories = isset($context['categories']) && is_array($context['categories']) 
            ? implode(', ', $context['categories']) 
            : '';
        
        $lang = get_option('wai_lang', 'tr-TR');
        $tone = get_option('wai_tone', 'samimi');
        
        $lang_instruction = ($lang === 'tr-TR') 
            ? 'Türkçe olarak yanıtla.' 
            : 'Respond in English.';
        
        $prompt = "Bu bir e-ticaret ürün görseli. ";
        if ($product_title) {
            $prompt .= "Ürün adı: {$product_title}. ";
        }
        if ($categories) {
            $prompt .= "Kategoriler: {$categories}. ";
        }
        
        $prompt .= "Görseli detaylı analiz et ve SEO uyumlu bir alt metin (alt text) oluştur. ";
        $prompt .= "Alt metin 125 karakteri geçmemeli, açıklayıcı ve erişilebilirlik standartlarına uygun olmalı. ";
        $prompt .= "Sadece alt metni döndür, başka açıklama ekleme. {$lang_instruction}";

        $messages = [
            [
                'role' => 'user',
                'content' => [
                    [
                        'type' => 'text',
                        'text' => $prompt
                    ],
                    [
                        'type' => 'image_url',
                        'image_url' => [
                            'url' => $image_url,
                            'detail' => 'auto' // auto, low, high
                        ]
                    ]
                ]
            ]
        ];

        $body = [
            'model' => 'gpt-4o-mini', // Vision destekleyen model
            'messages' => $messages,
            'max_tokens' => 150,
            'temperature' => 0.7
        ];

        $resp = wp_remote_post(self::endpoint(), [
            'timeout' => 60, // Vision biraz daha uzun sürebilir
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
            $msg = $data['error']['message'] ?? 'OpenAI Vision API hatası';
            error_log('WAI Vision Error: ' . $msg . ' (Code: ' . $code . ')');
            return new WP_Error('wai_vision_error', $msg, ['status' => $code, 'data' => $data]);
        }

        $alt_text = $data['choices'][0]['message']['content'] ?? '';
        $alt_text = trim($alt_text);
        
        // Alt metni 125 karakterle sınırla (SEO için)
        if (strlen($alt_text) > 125) {
            $alt_text = substr($alt_text, 0, 122) . '...';
        }

        return $alt_text;
    }

    /**
     * Mock Vision (API anahtarı yoksa)
     */
    public static function vision_alt_mock($attachment_id, $fallback_title = '') {
        $title = get_the_title($attachment_id);
        if (!$title && $fallback_title) $title = $fallback_title;
        return $title ? ($title . ' ürün görseli, yüksek kalite fotoğraf') : 'Ürün görseli';
    }
}
