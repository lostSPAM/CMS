=== LostSpam ===
Contributors: lostspam
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.0.0

Server-side LostSpam checks for WordPress, Contact Form 7, WPForms,
Elementor Pro Forms, Gravity Forms, Ninja Forms and WooCommerce.

Installation:
1. Copy the `lostspam` directory to `wp-content/plugins/` and activate it.
2. Open Settings > LostSpam.
3. Enter the LostSpam activation/API key and save.
4. Click Test API and license.
5. Select REVIEW, BLOCK and API-outage behavior.

The API endpoint is intentionally internal and is not configurable or exposed
in the administration screen. The activation key is cleared after successful
activation; encrypted access and refresh tokens are stored in WordPress options.
