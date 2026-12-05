# LostSpam CMS plugins

Source packages for every CMS currently published in `data/cms.json`:

- `WordPress/` (WordPress, WooCommerce and popular form plugins)
- `Joomla/`
- `Drupal/`
- `OpenCart/`
- `PrestaShop/`
- `Magento/`

Every integration is server-side. The production API endpoint is compiled into
the plugin and is deliberately absent from the settings UI. An administrator
enters an activation/API key, tests it, and the plugin stores the JWE access and
refresh tokens returned by LostSpam.

Common defaults:

- `review`: keep the normal CMS flow and prefix an outgoing subject with
  `[REVIEW]`;
- `block`: keep the normal CMS flow and prefix an outgoing subject with
  `[SPAM]`;
- visitor notification: disabled;
- LostSpam/API outage: fail open and continue the normal CMS flow.

For `review` and `block`, the administrator can instead choose `Delete`. If
visitor notification is disabled, a deleted submission receives the least
revealing normal/generic response supported by that CMS. If it is enabled, the
visitor receives the configured spam message. API failures can be changed to a
public site error.

All PHP source intentionally uses PHP 7.4-compatible syntax. CMS releases that
require a newer PHP runtime can execute the same source without PHP 8-only
syntax being required by the plugin.
