=== Lite Shipping Counter & Notice ===
Contributors: lruizcode, bubuku
Author URI: https://www.bubuku.com/
Tags: woocommerce, free shipping, cart, checkout, notification bar
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.0.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight notice for WooCommerce that shows how much is left to unlock free shipping.

== Description ==

Lite Shipping Counter & Notice displays a simple message in Cart and/or Checkout telling customers how much they need to add to qualify for free shipping.

**Features:**

* Toggle enable/disable globally
* Custom message text with %%amount%% placeholder
* Show on Cart and/or Checkout pages
* Optional built-in styling or disable for custom CSS
* Background & text color customization
* Rounded corners option
* Ultra lightweight on classic Cart/Checkout pages
* Modern React-based settings page
* HPOS compatible
* Multilingual Compatibility: WPML, Polylang, TranslatePress, qTranslate-X, Weglot, WordPress locale (fallback)

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` directory.
2. Activate the plugin through the 'Plugins' screen.
3. Go to WooCommerce → Free Shipping Notice to configure.
4. Make sure you have a Free Shipping method configured with a minimum amount.

== Frequently Asked Questions ==

= Does it add scripts or styles to the frontend? =

On classic Cart/Checkout pages, no extra frontend stylesheet is loaded; the notice uses minimal inline styles when built-in styling is enabled. On WooCommerce Cart/Checkout Blocks, a small block integration script is loaded only on the relevant block page. If you disable built-in styling, the notice keeps the `lscn-notice` CSS class for custom styling.

= What placeholder can I use in the message? =

Use `%%amount%%` to display the remaining amount with currency formatting.

= Why is the notice not showing? =

The notice only appears when:
1. The plugin is enabled
2. You have a Free Shipping method with a minimum order amount configured
3. The cart total is below the free shipping threshold
4. You're on the Cart or Checkout page (depending on settings)

== Screenshots ==

1. Settings page with all options.
2. Notice example on Cart page.
3. Notice example on Checkout page.

== SUPPORT ==

**Need help or have a suggestion?**
Please use the [official WordPress.org Support Forum](https://wordpress.org/support/plugin/lite-shipping-counter-notice/) for any issues related to the plugin.
    
**Want to know more?**
Show your customers how much is left to get free shipping: the [plugin page](https://plugins.bubuku.com/plugins/lite-shipping-counter-notice/) explains how it works, what it records and what it deliberately leaves out. For anything else, or to get in touch with the development team, visit our [official website](https://www.bubuku.com/).

**Like the plugin?**
Please [leave a 5-star review](https://wordpress.org/support/plugin/lite-shipping-counter-notice/reviews/?filter=5) and help others discover Lite Shipping Counter & Notice.

== ABOUT BUBUKU_CODE ==

We develop custom solutions for WordPress focused on performance, accessibility, and maintainable code. Our work includes plugins, themes, and integrations designed to improve the daily workflow of marketing and content teams.

== Changelog ==

= 1.0.7 =
* Fix: the notice now respects free shipping coupons. With "A valid free shipping coupon OR a minimum order amount" it disappears once such a coupon is applied; with "...AND a minimum order amount" the counter only appears after the coupon is applied.
* Fix: the remaining amount follows WooCommerce's own free shipping rules (rounding and the "apply minimum order rule before coupon discount" option).
* Improvement: the default notice text is now translatable, and the settings screen and block scripts load their translations. A `.pot` file is included.
* Improvement: the notice is announced by screen readers when it updates (`role="status"`).
* Developer: new filters `lscn_free_shipping_threshold`, `lscn_remaining_amount`, `lscn_notice_text`, `lscn_notice_html` and `lscn_settings`.
* Cleanup: removed the unused "rounded" setting (square corners are kept as a 0px border radius).

= 1.0.6 =
* Fix: the plugin no longer forces a WooCommerce shipping calculation to read the free shipping threshold. It now resolves the shipping zone from the customer address without touching WooCommerce shipping rates or session cache.
* Fix: the notice icon is shown to the left of the text on themes where it appeared above it.
* Fix: the amount markup is preserved in the classic notice, and the notice no longer disappears after checkout updates on block themes.
* Fix: stale remaining amount in Cart/Checkout blocks after changing the shipping address; multilingual (Polylang) sites show the notice reliably.
* Fix: partial settings updates through the REST API no longer reset the other options.
* Performance: block scripts only load on pages that use the Cart/Checkout block, and not at all when the notice is disabled; removed an extra Store API request on every cart change; settings are autoloaded.
* Security: stricter REST validation, safer auto-deactivation, multisite-aware uninstall.
* UX/Accessibility: refreshed settings screen (higher text and button contrast, clearer success/error messages), a redesigned color picker.

= 1.0.5 =
* Hotfix: include compiled frontend assets (assets/build/) that were missing from the 1.0.4 release package.

= 1.0.4 =
* Improved build and release packaging process for production-ready distributions.
* Source maps are excluded from production ZIP files (assets/build/*.map).
* Minor hardening and WordPress.org compliance fixes for plugin checks.

= 1.0.3 =
* Requires PHP 8.0 or higher (raised from 7.4).
* Improved settings page UX and visual design: location pill selector, color pickers, border radius picker, and consistent card layout.
* Added live preview of the notice in the settings page — reflects current text, colors, and border radius in real time.
* Fixed free shipping notice not showing in WooCommerce Blocks (Cart and Checkout).
* Fixed multilingual settings mismatch between admin and frontend when using a single language.
* Added WPML filter fallbacks for language detection in REST API context.
* Settings storage migrated automatically to per-language option keys on first admin load.

= 1.0.2 =
* Added assets/build/ folder.

= 1.0.1 =
* Updated screenshots.

= 1.0.0 =
* Initial release.
