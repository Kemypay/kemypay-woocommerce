# KemyPay for WooCommerce

**Get paid in crypto by customers anywhere in the world, and by mobile money where that is how they pay.**

The official KemyPay payment gateway for WooCommerce. Your customer chooses KemyPay at checkout, pays on a secure,
mobile-first KemyPay page in their own language, and comes back to your store. The order is marked paid only when
KemyPay confirms it with a signed webhook.

## What you can collect

| | |
|---|---|
| **Crypto, worldwide** | USDT, USDC, BTC, ETH, SOL, TRX, TON, BNB, POL, LTC, DOGE on Bitcoin, Tron, Ethereum, Base, Solana, Polygon, BNB Chain, Arbitrum, Optimism, TON, Litecoin, Dogecoin. Price in USD, EUR or your own currency; the customer sees the exact crypto amount, an address and a QR code. Amounts of at least 1 USD. |
| **Mobile money** | 12 countries, 24 operators: Benin (MTN, Moov), Cameroon (MTN, Orange), Congo-Brazzaville (MTN, Airtel), Côte d'Ivoire (MTN, Orange), DR Congo (Vodacom M-Pesa, Airtel, Orange), Gabon (Airtel, Moov), Kenya (M-Pesa), Rwanda (MTN, Airtel), Senegal (Orange, Free), Sierra Leone (Orange), Uganda (MTN, Airtel), Zambia (MTN, Airtel, Zamtel). Offered when an operator takes the order currency. |

Classic checkout and the **Checkout block**. Compatible with **High-Performance Order Storage (HPOS)**. WordPress 6.5+,
WooCommerce 8.5+, PHP 7.4+.

## Install

Upload `kemypay-for-woocommerce.zip` in **Plugins → Add New → Upload Plugin**, then activate it.

## Quick start

1. **WooCommerce → Settings → Payments → KemyPay**: tick **Enable**, keep **Test mode** on.
2. Paste your test secret key `sk_test_…` (KemyPay space, **Developers → API keys**).
3. **Developers → Webhooks**: add the webhook URL shown in the settings (`https://your-store.example/?wc-api=kemypay`),
   tick the `payment_session.*` events, and paste the signing secret `whsec_…` in the plugin.
4. Place an order of `49.00` USD and choose **Crypto or mobile money**.

What the plugin sends to KemyPay when the customer places the order (`POST /v1/payment-sessions`):

```json
{
  "amount": "49.00",
  "currency": "USD",
  "reference": "wc-3f9a1c-1042-1",
  "description": "Order #1042",
  "return_url": "https://acmeshop.example/checkout/order-received/1042/?key=…",
  "cancel_url": "https://acmeshop.example/checkout/",
  "customer_email": "customer@example.com",
  "metadata": { "order_id": "1042", "source": "woocommerce" }
}
```

The amount is always a string, computed from the order total (never a float). The customer is redirected to the
session `url`.

## The example, step by step

[`examples/README.md`](examples/README.md) runs a local WooCommerce store in test mode with Docker, and signs a test
webhook when KemyPay cannot reach your laptop.

**1. Settings.** Keys, webhook URL, payment methods (crypto, mobile money or both), payment page language.

![KemyPay settings in WooCommerce](docs/screenshots/woocommerce-settings.png)

**2. Checkout.** KemyPay is one payment method, in the classic checkout and the Checkout block.

![KemyPay at checkout](docs/screenshots/woocommerce-checkout.png)

**3. The hosted payment page.** The customer chooses crypto or mobile money, in their language (38 languages).

![Hosted page: crypto or mobile money](docs/screenshots/hosted-page-choice.png)

**4. Crypto.** Network and coin, exact amount, address and QR code, live status.

![Hosted page: crypto](docs/screenshots/hosted-page-crypto.png)

**5. Mobile money.** Country, operator, phone number; the customer approves on their phone.

![Hosted page: mobile money](docs/screenshots/hosted-page-mobile-money.png)

**6. Paid.** The webhook marks the order paid, with a note saying how.

![Order paid by KemyPay](docs/screenshots/woocommerce-order-paid.png)

## Webhooks

The plugin listens on `https://your-store.example/?wc-api=kemypay`. For each delivery it:

1. verifies the `X-KemyPay-Signature` header (`t=…,v1=…`, HMAC-SHA256 of `"<t>.<raw body>"`, constant-time compare,
   refused beyond 5 minutes). Test events need the test secret, live events the live secret;
2. finds the order from `metadata.order_id` and checks the session is one this order created (several stores can
   share one KemyPay account);
3. on `payment_session.completed`, checks the **amount and currency** against the session and the order total, then
   calls `payment_complete()` **once** (the event id is remembered, and a lock stops two deliveries at the same time).

| Event | What happens to the order |
|---|---|
| `payment_session.completed` | Marked paid (Processing), with a note: crypto or mobile money, test mode or live. |
| `payment_session.completed`, crypto **underpaid** (`wrong_amount`) | On hold, not paid, with a note. |
| `payment_session.completed`, amount or currency **not matching** | On hold, not paid, with a note. |
| `payment_session.completed` for an order **already paid** by another session | Note "second payment received": settle it with the customer. |
| `payment_session.payment_failed` | Note; the customer can try again on the same page. |
| `payment_session.expired`, `payment_session.cancelled` | Note only: **money received always counts**, a late payment still marks the order paid. |

The plugin answers `200` to events that are not for this store, `400` to a bad signature, `409` when the order is
being updated (KemyPay retries).

## Errors

If KemyPay refuses to open the payment page, the customer sees a short message and can choose another method. The
order gets a note with the KemyPay error code and request id, and the details go to **WooCommerce → Status → Logs**,
source `kemypay`. Keys and secrets are never written in notes or logs.

| Code | Usual cause | What to do |
|---|---|---|
| `AUTHENTICATION_FAILED` | Wrong or revoked key | Copy the key again from **Developers → API keys**. |
| `IP_NOT_ALLOWED` (403) | Live key, IP allowlist on, and this server is not in it | Add the IP address of your server in **Developers → API keys → IP allowlist**. |
| `BUSINESS_NOT_VERIFIED` (403) | Live key, business not verified yet | Use test mode meanwhile. |
| `VALIDATION_ERROR` (422) | For example crypto under 1 USD, or no mobile money for this currency | `details.methods` in the log says why. |

Quote the request id to [hi@kemypay.com](mailto:hi@kemypay.com).

## Test mode

With test mode on, the plugin uses your `sk_test_…` key: no real money moves, and the payment page shows a
"Test mode" banner. Crypto runs on public test networks (for example USDT on Tron Nile) with free test coins. Mobile
money is simulated by the last digits of the phone number: `789` paid, `129` paid after about 60 seconds, `049`
failed. You can send a test event from KemyPay with `POST /v1/webhooks/{code}/test-event`: as its session does not
belong to an order, the plugin acknowledges it and changes nothing. To mark a test order paid without paying, use
[`examples/send-test-webhook.php`](examples/send-test-webhook.php).

## Going live

1. Your business is verified by the KemyPay team.
2. If you turned on the IP allowlist of your live key, add the IP address of your server to it.
3. Add the webhook URL in live mode, tick `payment_session.*`, and paste the **live** signing secret.
4. Paste the live secret key `sk_live_…`, turn test mode off, and place a small real order.

## Good to know

- **Refunds are not supported** by this plugin: settle a refund directly with your customer.
- A session can be paid for 15 minutes. If the customer comes back later, or the order changed, the plugin opens a
  new session with a new reference; the old one stays known, so a late payment still counts.
- The reference prefix (`wc-` and 6 characters of your site address by default) keeps references unique when several
  stores share one KemyPay account.
- No third-party library is bundled: the plugin talks to the API through the WordPress HTTP API, with the behaviour of
  the official SDKs (User-Agent `KemyPay-SDK/php/…`, `X-KemyPay-Client`, a new `X-Request-ID` per attempt, retries on
  reads only, never on a payment creation).

## Development

```bash
composer install
vendor/bin/phpunit        # no WordPress needed: functions are stubbed, no network, no real key
phpcs                     # WordPress Coding Standards (phpcs.xml.dist), with WPCS 3 installed
php bin/make-pot.php      # languages/kemypay-for-woocommerce.pot
bin/build-zip.sh          # build/kemypay-for-woocommerce.zip
```

## Links

- KemyPay: https://kemypay.com
- Documentation: https://docs.kemypay.com
- Payment sessions: https://docs.kemypay.com/guides/payment-sessions
- Webhooks: https://docs.kemypay.com/guides/webhooks
- Support: [hi@kemypay.com](mailto:hi@kemypay.com)

MIT License © Kemite Group, LLC.
