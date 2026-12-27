=== WezaPay for WooCommerce ===
Contributors: joscript
Tags: mobile money, m-pesa, orange money, payment gateway, africa
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept M-Pesa, Orange Money, Airtel Money, MTN MoMo and Moov Money in your WooCommerce store with WezaPay.

== Description ==

WezaPay for WooCommerce adds a "Mobile Money (WezaPay)" payment method to your store.

At checkout, the customer is redirected to the secure WezaPay payment page. They choose their operator, approve the payment on their phone, then return to your store. The order moves to "Processing" as soon as WezaPay confirms the payment.

**Highlights**

* Operators: M-Pesa, Orange Money, Airtel Money, MTN MoMo, Moov Money (depending on the country).
* Currencies: CDF and USD (DR Congo), XOF (Côte d'Ivoire, Benin).
* Safe confirmation: an order is only marked as paid after a **signed** payment notification (HMAC-SHA256) or a server-side check with the WezaPay API, never because of the return URL alone.
* The amount **and** the currency are checked before an order is confirmed.
* Test mode with simulated payments (no money is charged).
* Compatible with High-Performance Order Storage (HPOS) and with the Cart and Checkout blocks.
* Optional logging in the WooCommerce logs. Secret keys are never logged.
* Translations: English and French included.

You need a WezaPay merchant account to use this plugin. Create one for free at [appwezapay.wezafiles.com](https://appwezapay.wezafiles.com/register). Developer documentation: [wezapay.wezafiles.com/documentation/widgets](https://wezapay.wezafiles.com/documentation/widgets).

== External services ==

This plugin connects to the WezaPay payment service (https://appwezapay.wezafiles.com), operated by Ets Talanta Biz. It is required to create Mobile Money payments and to check their status.

What is sent, and when:

* When a customer chooses WezaPay and places an order, the plugin sends a signed request to WezaPay with: your merchant ID, the order amount, currency, reference and short description, the order number and order key, your site address, the return URL, and the customer's billing first name, last name and phone number.
* When the customer returns to your store, or when the order status needs to be checked, the plugin asks WezaPay for the payment status of that order. This request is authenticated with your WezaPay key.
* WezaPay sends payment notifications to your store at `/wc-api/wezapay/`. The plugin only accepts notifications with a valid signature.

No data is sent to WezaPay until a customer places an order with this payment method. Payments are processed by licensed Mobile Money operators through WezaPay's payment partner, pawaPay.

* WezaPay terms of use: https://wezapay.wezafiles.com/pages/cgu
* WezaPay privacy policy: https://wezapay.wezafiles.com/pages/privacy

== Installation ==

1. In WordPress, go to **Plugins › Add New**, search for "WezaPay", then click **Install Now** and **Activate**.
2. WooCommerce (version 7.0 or later) must be installed and active.

Manual installation: upload the `wezapay-for-woocommerce` folder to `wp-content/plugins/`, then activate the plugin.

**Setup**

1. Sign in to your WezaPay dashboard and open the **Widgets** page. You will find:
   * your **merchant ID** (the slug of your Pro Page, for example `boutique-ruth`);
   * your **live key** (starts with `whsec_`);
   * your **test key** (starts with `whsec_test_`).
2. In WordPress, go to **WooCommerce › Settings › Payments** and open **WezaPay (Mobile Money)**.
3. Tick **Enable WezaPay Mobile Money payments**.
4. Enter your merchant ID, live key and test key.
5. Copy the **callback URL** shown at the bottom of the settings page (it looks like `https://your-store.com/wc-api/wezapay/`).
6. In WezaPay, on the **Widgets** page, paste it into the callback URL field and save.
7. Check that your store currency (**WooCommerce › Settings › General**) is the currency of your WezaPay account: CDF or USD in DR Congo, XOF in Côte d'Ivoire and Benin.
8. Save the settings.

Your site must use **https**: WezaPay only sends payment notifications to an https address, and only sends the customer back to your store if it uses https.

**Test mode**

1. Tick **Test mode** in the gateway settings (the test key must be filled in).
2. Place an order on your store and choose "Mobile Money (WezaPay)".
3. On the WezaPay page, the payment is simulated: no money is charged.
4. The order moves to "Processing" with the note "TEST payment (simulated)".
5. When everything works, **untick test mode**: the next payments are real.

In test mode, WezaPay sends the payment notification only once (no retries). If your callback URL cannot be reached, the order is still checked with the WezaPay API when the customer returns to the thank-you page.

For safety, a test payment notification received while test mode is off never confirms an order.

== Frequently Asked Questions ==

= Where do I find my merchant ID and keys? =

In your WezaPay dashboard, on the **Widgets** page. Never share your keys: they can be used to sign payments on your behalf.

= The order stays "Pending payment" although the customer paid. What should I do? =

Check that the callback URL is copied into WezaPay, that your site uses https, and that no firewall blocks requests to `/wc-api/wezapay/`. Turn on logging, then open **WooCommerce › Status › Logs** (source "wezapay"). WezaPay sends the payment notification again several times (after 1 min, 5 min, 15 min, 1 h, 3 h, 6 h, 12 h and 24 h) until your site answers correctly.

= Can a customer confirm an order by editing the return URL? =

No. The parameters added to the return URL are only a hint: the plugin then asks the WezaPay API (authenticated with your key) and only confirms the order if WezaPay confirms the payment, the amount and the currency.

= Why do I see "currency not accepted"? =

WezaPay accepts CDF, USD and XOF. If your store uses another currency, the payment cannot be started. Set your store currency to the currency of your WezaPay account.

= The order amount changed. Is that a problem? =

No. If the reference `WC-123` was already used for another amount, the plugin automatically creates a new reference `WC-123-<timestamp>`.

= Do XOF or CDF amounts have decimals? =

No. XOF and CDF amounts are sent rounded to the unit. USD amounts are sent with two decimals.

= Does the plugin work with the Checkout block? =

Yes. It works with the Cart and Checkout blocks and with the classic (shortcode) checkout.

= What happens when I delete the plugin? =

Its settings (including your keys) are deleted. The payment details saved in your orders are kept.

== Screenshots ==

1. WezaPay Mobile Money gateway listed in WooCommerce payment settings.
2. WezaPay gateway configuration page, showing the available settings.
3. WezaPay displayed as a payment method on the WooCommerce checkout page.
4. WezaPay secure payment page displayed to the customer.

== Changelog ==

= 1.1.1 =
* Callback data is sanitized before use.
* Translations are now provided by translate.wordpress.org.

= 1.1.0 =
* English source texts, with a French translation included.
* Readme: "External services" section with links to the WezaPay terms of use and privacy policy.
* Compatibility headers updated for WordPress 7.2 and WooCommerce 11.3.

= 1.0.0 =
* First version: WezaPay Mobile Money gateway, signed callback, check on return, test mode, HPOS and blocks compatibility.

== Upgrade Notice ==

= 1.1.1 =
Security hardening of the payment callback. No settings change.

= 1.1.0 =
Texts are now in English, with a French translation included. No settings change.
