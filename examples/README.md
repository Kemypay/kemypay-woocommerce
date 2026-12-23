# Example: a local test store

This example runs a real WooCommerce store on your laptop, with KemyPay in **test mode**. No real money moves.

## 1. Start the store

```bash
cd examples/local-store
docker compose up -d
```

Open http://localhost:8080, install WordPress, then install and activate **WooCommerce**. The plugin is already
mounted: activate **KemyPay for WooCommerce** in **Plugins**.

## 2. Set up KemyPay

In **WooCommerce → Settings → Payments → KemyPay**:

1. Tick **Enable** and keep **Test mode** on.
2. Paste your test secret key (`sk_test_…`) from your KemyPay space, **Developers → API keys**.
3. Keep **Crypto** and **Mobile money** in **Payment methods** to let the customer choose.

## 3. Pay a test order

Add a product to the cart (price it in USD, for example `49.00`), go to checkout, choose **Crypto or mobile money**
and place the order. You land on the KemyPay payment page:

- **crypto**: choose for example USDT on Tron; in test mode it runs on the Nile test network with free test coins;
- **mobile money**: on a session in a mobile money currency (for example XAF), type a test number ending in `789`
  (paid at once), `129` (paid after about 60 seconds) or `049` (failed).

The page sends you back to the order confirmation, which says the payment is being confirmed.

## 4. Receive the webhook

KemyPay must reach your store over HTTPS to send the webhook. Two ways:

- **A tunnel** (closest to real life): `cloudflared tunnel --url http://localhost:8080`, then in **Developers →
  Webhooks** add `https://<your tunnel>/?wc-api=kemypay`, tick the `payment_session.*` events and paste the signing
  secret (`whsec_…`) in **Test webhook signing secret**.
- **Without a tunnel**: sign a sample event yourself with the same algorithm KemyPay uses. Take the session id from
  the order notes, then:

```bash
php examples/send-test-webhook.php \
  --url="http://localhost:8080/?wc-api=kemypay" \
  --secret="whsec_fake_your_test_secret" \
  --order=1042 --session=6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10 --amount=49.00 --currency=USD
```

The order turns **Processing** with the note "KemyPay: payment received by crypto (test mode, no real money)".
Run the same command again: the answer is `Already processed`, and the order is paid only once.

## 5. Clean up

```bash
docker compose down -v
```
