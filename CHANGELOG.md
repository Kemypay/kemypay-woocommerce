# Changelog

## 0.1.0 — 2026-12-23

- First release of KemyPay for WooCommerce.
- Hosted payment page: crypto first, then mobile money, in 38 languages.
- Classic checkout and the WooCommerce Checkout block; compatible with High-Performance Order Storage.
- Orders marked paid only from a verified `payment_session.completed` webhook (signature, 5-minute window, session, amount and currency checked), once.
- Underpaid crypto and mismatched amounts put the order on hold; late payments still count.
- Test mode with test keys; refunds are not supported.
