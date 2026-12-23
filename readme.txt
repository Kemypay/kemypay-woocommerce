=== KemyPay for WooCommerce ===
Contributors: kemypay
Tags: crypto, mobile money, payment gateway, usdt, woocommerce
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Get paid in crypto by customers anywhere in the world, and by mobile money where that is how they pay.

== Description ==

KemyPay for WooCommerce adds one payment method to your checkout. Your customer is sent to a secure KemyPay payment page, pays, and comes back to your store. Your order is marked paid only when KemyPay confirms the payment with a signed webhook.

**What you can collect**

* **Crypto, from any wallet, anywhere in the world**: USDT, USDC, BTC, ETH, SOL, TRX, TON, BNB, POL, LTC, DOGE on Bitcoin, Tron, Ethereum, Base, Solana, Polygon, BNB Chain, Arbitrum, Optimism, TON, Litecoin and Dogecoin. Price in your own currency (USD, EUR…): the customer sees the exact crypto amount, an address and a QR code.
* **Mobile money**, where people pay from their phone: 12 countries and 24 operators (Benin, Cameroon, Congo-Brazzaville, Côte d'Ivoire, DR Congo, Gabon, Kenya, Rwanda, Senegal, Sierra Leone, Uganda, Zambia).

**Why merchants use it**

* Nothing to build: a hosted, mobile-first payment page in 38 languages.
* Classic checkout and the Checkout block. Compatible with High-Performance Order Storage (HPOS).
* Safe by design: the amount is fixed by your server, the order is paid only from a verified webhook (signature, 5-minute window, amount and currency checked), once, even if the webhook arrives twice.
* Test mode with test keys: no real money moves.

**Refunds** are not supported by this plugin. Settle a refund directly with your customer.

== External services ==

This plugin connects to KemyPay, the payment service that processes the payments:

* When the customer places an order, your server calls `https://api.kemypay.com/v1/payment-sessions` with your secret key. It sends the order amount and currency, a reference made of the order number, the order id, the return and cancel URLs of your store and, if you keep the option on, the billing email for the receipt.
* The customer is then sent to the KemyPay payment page on `https://kemypay.com`, where they pay.
* KemyPay calls back your store (`/?wc-api=kemypay`) with signed webhooks.

Service: https://kemypay.com — Documentation: https://docs.kemypay.com — Terms of service: https://kemypay.com/en/terms — Privacy policy: https://kemypay.com/en/privacy

== Installation ==

1. Install and activate the plugin (WooCommerce must be active).
2. Go to **WooCommerce → Settings → Payments → KemyPay**.
3. Paste your test secret key (`sk_test_…`) from your KemyPay space, **Developers → API keys**.
4. In **Developers → Webhooks**, add the webhook URL shown on the settings page, tick the `payment_session.*` events, and paste the signing secret (`whsec_…`) in the plugin.
5. Place a test order. When you are ready, add your live key and live webhook secret, and turn test mode off.

Live payments need a business verified by the KemyPay team. If you turn on the IP allowlist of your live key, add the IP address of your server to it.

== Frequently Asked Questions ==

= When is the order marked paid? =

Only when the signed `payment_session.completed` webhook arrives and matches the order (session, amount, currency). The return to your store is never taken as a proof of payment. A crypto payment can take a few minutes to be confirmed.

= What if the customer pays after the session expired? =

Money received always counts: a late payment still marks the order paid, even if WooCommerce cancelled it meanwhile.

= What if the customer sends too little crypto? =

The order is put on hold with a note, and is not marked paid. Check the payment in your KemyPay space.

= Can I offer only crypto, or only mobile money? =

Yes: choose the payment methods in the settings.

= Does it support refunds or subscriptions? =

No. Refunds are not supported by this plugin.

= Which language is the payment page in? =

The customer's browser language by default (38 languages), or the language of your store if you choose it. The customer can always change it.

== Screenshots ==

1. The KemyPay settings in WooCommerce.
2. KemyPay at checkout.
3. The hosted payment page: crypto or mobile money, in the customer's language.
4. Paying in crypto: exact amount, address and QR code.

== Changelog ==

= 0.1.0 =
* First release: hosted payment page (crypto and mobile money), classic checkout and Checkout block, HPOS, signed webhooks, test mode.
