=== Woo AI Product Content ===
Contributors: ruzgar
Requires at least: 6.0
Tested up to: 6.6
Requires PHP: 8.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Tags: woocommerce, ai, content, seo, images, vision, accessibility

Professional AI-powered content generator for WooCommerce products with real OpenAI integration.

== Description ==
- Generate product long/short descriptions, meta titles and tags with OpenAI GPT-4o-mini
- **NEW:** Real image analysis with OpenAI Vision API - automatically generates SEO-friendly alt texts
- Analyzes both featured images and product gallery images
- Supports Turkish and English languages
- Multiple tone options (friendly, formal, technical)
- Configurable settings for regenerating existing content

== Installation ==
1. Upload the `woocommerce-ai-content` folder to `/wp-content/plugins/`.
2. Activate the plugin from Plugins page.
3. Ensure WooCommerce is active.
4. Go to **Woo AI** menu, set language and tone (API optional in prototype).

== Usage ==
- From Products list, select items and choose **AI ile Açıklama Oluştur** (synchronous prototype).
- Or use the per-row action **AI ile oluştur (prototip)**.

== Changelog ==
= 0.2.0 =
* Added real OpenAI Vision API integration for image analysis
* Generate SEO-friendly alt texts for featured and gallery images
* New Vision settings: enable/disable and control regeneration
* Improved error handling and logging for API calls
* Alt text limited to 125 characters for SEO best practices
* Fallback to mock data when API key is not configured

= 0.1.3 =
* Real OpenAI GPT-4o-mini integration for content generation
* Structured JSON output with guaranteed format
* Support for multiple languages and tones

= 0.1.1 =
* Synchronous bulk processing, per-row quick action, admin notice
