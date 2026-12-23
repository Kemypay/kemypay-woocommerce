=== KemyPay for WooCommerce ===
Contributors: kemypay
Tags: crypto, mobile money, payment gateway, usdt, woocommerce
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Accept crypto from customers anywhere in the world, and mobile money where people pay by phone. One payment method, one hosted page, paid orders only.

== Description ==

**KemyPay for WooCommerce** adds one payment method to your store that opens two new markets at once: customers who pay with **crypto from any wallet, anywhere in the world**, and customers who pay with **mobile money** from their phone.

Your customer clicks "Place order", pays on a secure KemyPay page in their own language, and comes back to your store. Your order is marked paid **only** when KemyPay confirms the payment with a signed webhook. No card data, no wallet to run, nothing to build.

= What your customers can pay with =

**Crypto, from any wallet or exchange, worldwide (shown first)**

* Coins: USDT, USDC, BTC, ETH, SOL, TRX, TON, BNB, POL, LTC and DOGE.
* Networks: Bitcoin, Tron, Ethereum, Base, Solana, Polygon, BNB Chain, Arbitrum, Optimism, TON, Litecoin and Dogecoin.
* Your prices stay in your store currency (USD, EUR…). The customer sees the exact crypto amount to send, the address and a QR code to scan, with a countdown.
* Stablecoins (USDT, USDC) keep the value of the dollar: no price swings for you or your customer.

**Mobile money, where people pay from their phone**

* 12 countries and 24 operators: Benin (MTN, Moov), Cameroon (MTN, Orange), Congo-Brazzaville (MTN, Airtel), Côte d'Ivoire (MTN, Orange), DR Congo (Vodacom M-Pesa, Airtel, Orange), Gabon (Airtel, Moov), Kenya (M-Pesa), Rwanda (MTN, Airtel), Senegal (Orange, Free), Sierra Leone (Orange), Uganda (MTN, Airtel) and Zambia (MTN, Airtel, Zamtel).
* The customer enters their phone number and approves the payment with their PIN. No app to install, no card needed.

= How it works =

1. At checkout, the customer chooses **"Crypto or mobile money"** (classic checkout or the Checkout block).
2. Your store creates a KemyPay payment session with the exact order amount, fixed by your server.
3. The customer pays on the **KemyPay hosted page**: mobile-first, in 38 languages, with your store name.
4. KemyPay sends a **signed webhook** to your store. The plugin checks the signature, the amount and the currency, then marks the order paid. Once, even if the webhook arrives twice.
5. The customer is sent back to your "Thank you" page.

= Why merchants choose it =

* **New customers, worldwide.** Sell to people who do not have a card, or who prefer to pay in crypto or from their phone.
* **Paid orders only.** The return to your store is never taken as proof of payment: only a verified webhook marks the order paid.
* **Nothing to build.** No crypto wallet, no node, no exchange account. The hosted page does the hard part.
* **Your customer's language.** 38 languages, right-to-left included. The customer can switch at any time.
* **Works with modern WooCommerce.** Classic checkout and the Checkout block, High-Performance Order Storage (HPOS) compatible.
* **Safe by design.** Your secret key stays on your server, the amount is set by your server, signatures are checked in constant time with a 5-minute window.
* **Honest edge cases.** A late payment still counts and marks the order paid. A crypto payment that is too small puts the order on hold with a note, never "paid".
* **Test mode.** Test keys, a "Test mode" banner on the payment page, no real money. Switch to live keys when you are ready.
* **You choose.** Offer crypto and mobile money, or only one of them. Change the title and description shown at checkout.
* **Open source.** MIT license, code on GitHub: https://github.com/Kemypay/kemypay-woocommerce

= What you need =

* A free KemyPay account: https://kemypay.com/en/register
* Test keys work at once. Live payments need your business to be verified by the KemyPay team.
* Pricing: https://kemypay.com/en/pricing

**Refunds** are not handled by this plugin: settle a refund directly with your customer.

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

= Do I need a crypto wallet or a mobile money account? =

No. KemyPay receives the payment for you. You see every payment in your KemyPay space.

= Which countries can buy from me? =

Crypto works for customers anywhere in the world, from any wallet or exchange. Mobile money works in the 12 countries listed above.

= Is there a minimum amount? =

Crypto is offered for orders of at least 1 USD (or the same value in your currency). Mobile money is offered when an operator takes the order currency.

= Can I try it without real money? =

Yes. Turn on test mode and use your test secret key (`sk_test_…`). The payment page shows a "Test mode" banner, and no real money moves.

= Which language is the payment page in? =

The customer's browser language by default (38 languages), or the language of your store if you choose it. The customer can always change it.

== Screenshots ==

1. Checkout: one payment method, "Crypto or mobile money", in the Checkout block or the classic checkout.
2. The KemyPay hosted page: the customer chooses crypto or mobile money, in their own language.
3. Paying in crypto: exact amount, address, QR code and countdown, from any wallet in the world.
4. Paying by mobile money: phone number, operator, and approval with the PIN on the phone.
5. The order is marked paid only after the signed webhook, with a note on the order.
6. Settings: payment methods, test and live keys, webhook secret, payment page language.

== Changelog ==

= 0.1.0 =
* First release: hosted payment page (crypto and mobile money), classic checkout and Checkout block, HPOS, signed webhooks, test mode.
