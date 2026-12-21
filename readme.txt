=== Snapchat for WooCommerce ===
Contributors: automattic, woocommerce
Tags: woocommerce, woo, snapchat, product feed, ads
Tested up to: 7.2
Stable tag: 1.0.11
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Integrate your WooCommerce store with Snapchat Ads to track conversions and export products for advertising.

== Description ==

Snapchat for WooCommerce seamlessly integrates your WooCommerce store with Snapchat's powerful advertising platform, enabling you to reach millions of potential customers through engaging visual ads.

Connect your Snapchat Business account to automatically sync your product catalog, create targeted advertising campaigns, and track conversions directly from your WooCommerce dashboard. The plugin provides a streamlined setup process with step-by-step guidance to get your first campaign running quickly.

Key features include product catalog export for Snapchat's Dynamic Ads, Conversion tracking to measure campaign performance, and Pixel tracking to build custom audiences. The integration works through WooCommerce's Marketing menu, providing a familiar interface for managing your Snapchat advertising alongside other marketing channels.

Whether you're looking to increase brand awareness, drive sales, or re-engage existing customers, Snapchat for WooCommerce provides the tools you need to create effective advertising campaigns that convert visitors into customers.

== FAQ ==

= Does the plugin use any external services? =
Yes, it uses a [Jetpack](https://jetpack.com/) account to connect and communicate with the [Snapchat](https://www.snapchat.com) API.

== Changelog ==

= 1.0.11 - 2026-12-21 =
* Fix - Prevent fatal errors when WordPress.com token checks fail and preserve the shared connection during timeouts.
* Fix - Report the quantity catalog Add to Cart buttons add in Snapchat Pixel and Conversions API events.
* Fix - Show an error notice instead of a broken page when the WordPress.com connection fails.
* Fix - Snapchat tracking errors on sites not served over HTTPS.
* Fix - Validate the Snapchat config ID and products token before using them in WCS requests.
* Tweak - Bump WooCommerce minimum supported version to 11.2.
* Tweak - Bump WooCommerce "tested up to" version to 11.4.
* Tweak - Bump WordPress "Tested up to" version to 7.2.

= 1.0.10 - 2026-11-30 =
* Fix - Remove the unused Jetpack disconnect REST endpoint.
* Fix - Require a one-time OAuth state when completing the Snapchat connection.

= 1.0.9 - 2026-11-16 =
* Fix - Variation forms no longer stay stuck loading when Snapchat tracking data is missing from the page.
* Tweak - Bump WooCommerce "tested up to" version to 11.3.

[See changelog for all versions](https://raw.githubusercontent.com/woocommerce/snapchat-for-woocommerce/trunk/changelog.txt).
