=== Woo AI Product Content ===
Contributors: ruzgar
Requires at least: 6.0
Tested up to: 6.6
Requires PHP: 8.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Tags: woocommerce, ai, content, seo, images

A prototypical plugin that generates WooCommerce product content via AI.

== Description ==
- Generate product long/short descriptions, meta titles and tags.
- Choose model and temperature; select which fields to generate.
- Async queue via WP-Cron from bulk actions and REST.
- Uses real OpenAI Chat Completions with Structured Outputs when API key is set.

== Installation ==
1. Upload the `woocommerce-ai-content` folder to `/wp-content/plugins/`.
2. Activate the plugin from Plugins page.
3. Ensure WooCommerce is active.
4. Go to **Woo AI** menu, set language and tone (API optional in prototype).

== Usage ==
- From Products list, select items and choose **AI ile Açıklama Oluştur**; items are queued.
- Per-row action also queues the job.
- REST: POST `/wp-json/wc-ai/v1/queue/<productId>` to schedule; `/generate/<productId>` triggers immediately.

== Changelog ==
= 0.2.0 =
Settings for model, temperature, and field toggles; async queue; list columns; REST queue.

= 0.1.1 =
Synchronous bulk processing, per-row quick action, admin notice.
