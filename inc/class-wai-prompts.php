<?php
if (!defined('ABSPATH')) exit;

class WAI_Prompts {
    public static function product_prompt($ctx) {
        $lang  = $ctx['lang'];
        $tone  = $ctx['tone'];
        $title = $ctx['title'];
        $bullets = $ctx['bullets'];
        $sku   = $ctx['sku'];
        $cats  = implode(', ', $ctx['categories']);
        $attrs = $ctx['attributes_text'];

        $sys = [
            'role' => 'system',
            'content' => "Sen bir e-ticaret SEO yazarısın. Dil: {$lang}. Ton: {$tone}. Sadece geçerli JSON döndür."
        ];
        $usr = [
            'role' => 'user',
            'content' =>
"Ürün başlığı: \"{$title}\"
SKU: {$sku}
Kategoriler: {$cats}
Özellikler: {$attrs}
Kısa maddeler: {$bullets}

İstenen JSON:
{
  \"long_description\": \"120–200 kelime; fayda odaklı; teknik doğru\",
  \"short_description\": \"80–120 karakter\",
  \"meta_title\": \"~60 karakter\",
  \"tags\": [\"5–10 kısa etiket\"]
}"
        ];
        return [$sys, $usr];
    }
}
