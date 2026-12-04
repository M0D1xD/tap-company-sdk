# Tap Company Laravel SDK

Full-platform Laravel SDK for the [Tap Payments API](https://developers.tap.company/reference/api-endpoint).

Supports Laravel **12–13** and PHP **8.2+**.

> **Disclaimer:** This package is **not** an official product of [Tap Company](https://www.tap.company) / Tap Payments, and is **not** affiliated with, endorsed by, or maintained by their developers. It is a personal, vibe-coded Laravel SDK built independently to provide a nicer developer experience on top of the public [Tap Payments API](https://developers.tap.company/reference/api-endpoint). Use at your own risk; API behavior and docs may change without notice.

## Installation

```bash
composer require m0d1xd/tap-company-sdk
```

Publish the config:

```bash
php artisan vendor:publish --tag=tap-config
```

## Configuration

You can supply any Tap setting via **`.env`**, the **published config file**, or **`Tap::configure()`** in code. The SDK always reads `config('tap.*')` — `env()` is only a convenience default in the config file.

### Environment variables

Copy [`.env.example`](.env.example) into your Laravel app `.env` (or merge the `TAP_*` keys):

```env
TAP_SECRET_KEY=sk_live_xxx
TAP_PUBLIC_KEY=pk_live_xxx
TAP_MERCHANT_ID=your_merchant_id
TAP_TEST_MODE=false
TAP_SECRET_KEY_TEST=sk_test_xxx
TAP_PUBLIC_KEY_TEST=pk_test_xxx
TAP_MERCHANT_ID_TEST=your_test_merchant_id
TAP_BASE_URL=https://api.tap.company/v2/
TAP_WEBHOOK_ENABLED=true
TAP_WEBHOOK_PATH=tap/webhook
TAP_LOGGING_ENABLED=true
TAP_DEBUG=false
```

### Test mode

Set the `*_TEST` variables alongside your live keys. When test mode is on, the SDK uses `TAP_SECRET_KEY_TEST`, `TAP_PUBLIC_KEY_TEST` and `TAP_MERCHANT_ID_TEST` instead of the live values. Tap uses the same API URL for both modes, so only the credentials change.

`TAP_TEST_MODE` sets the default. To switch at runtime (for example, when your front end or an admin toggle asks for test mode), call `Tap::testMode()` before making requests. The runtime call overrides the env value:

```php
Tap::testMode($request->boolean('test_mode'));   // or Tap::testMode() / Tap::testMode(false)

Tap::isTestMode();   // bool
Tap::publicKey();    // pk_test_… or pk_live_…, for the client-side Card SDK
Tap::merchantId();   // merchant ID for the current mode

Tap::charges()->create($payload); // sent with the matching secret key and merchant.id
```

`Tap::configure(['test_mode' => true])` works as well. Test mode never falls back to the live keys. If `TAP_SECRET_KEY_TEST` is missing, requests throw a `TapException` instead of reaching Tap with live credentials. The webhook endpoint accepts signatures made with either the live or the test secret (see [`docs/webhooks.md`](docs/webhooks.md#signature-and-responses)).

### Request logging

Set `TAP_LOGGING_ENABLED=true` to write every outgoing API call and incoming webhook to `storage/logs/tap.log` via the dedicated `tap` log channel. Outgoing entries include method, URL, status, redacted headers, and the JSON body actually sent (so `PaymentSource` objects log as `{"id":"src_kw.knet"}`). Disable bodies with `TAP_LOGGING_PAYLOADS=false` (headers are still recorded), or point `TAP_LOGGING_CHANNEL` at another Laravel channel (e.g. `stack`) if you prefer.

### Debugging requests

Set `TAP_DEBUG=true` to dump each outgoing request (redacted headers and JSON body) to the console or browser before it is sent. For a single call:

```php
Tap::dump()->charges()->create($payload); // print, then send
Tap::dd()->charges()->create($payload);   // print and halt before sending
```

`Tap::dd()` is code-only — there is no env flag that can halt requests in production. Secrets such as the Bearer token are always redacted.

### Published config

After `php artisan vendor:publish --tag=tap-config`, edit `config/tap.php` and set values directly if you prefer not to use `.env`:

```php
'secret_key' => 'sk_test_xxx',
'webhook' => [
    'enabled' => true,
    'path' => 'payments/tap/webhook',
],
```

### Programmatic configuration

Set any option at runtime from a service provider (before the Tap client is first resolved):

```php
use TapCompany\LaravelSdk\Facades\Tap;

public function boot(): void
{
    Tap::configure([
        'secret_key' => $this->resolveTapSecret(),
        'merchant_id' => 'merchant_xxx',
        'webhook' => [
            'enabled' => true,
            'path' => 'payments/tap/webhook',
        ],
    ]);
}
```

Authentication uses `Authorization: Bearer {secret_key}` against Tap’s REST API.

## Object examples

Full Tap request/response JSON samples (sourced from the official reference `.md` pages) live in [`docs/examples/`](docs/examples/README.md) — charges, authorizations, refunds, customers, tokens, cards, invoices, intents, payouts, marketplace leads/businesses/merchants/destinations, files, disputes, connect, and webhooks.

## Quick start — charge

```php
use TapCompany\LaravelSdk\Facades\Tap;

$charge = Tap::charges()->create([
    'amount' => 10,
    'currency' => 'KWD',
    'customer' => [
        'first_name' => 'John',
        'email' => 'john@example.com',
        'phone' => [
            'country_code' => '965',
            'number' => '50000000',
        ],
    ],
    'source' => ['id' => 'src_all'],
    'redirect' => ['url' => route('checkout.callback')],
    'post' => ['url' => route('tap.webhook')],
]);

return redirect()->away(data_get($charge->toArray(), 'transaction.url'));
```

Optional idempotency:

```php
Tap::charges()->create($payload, idempotencyKey: $order->id);
```

### Typed payment sources

`TapCompany\LaravelSdk\Data\PaymentSource` gives you autocomplete instead of raw `['id' => 'src_...']` arrays. It implements `Arrayable`/`JsonSerializable`, so an instance can be dropped straight into the `source` key of any charge/authorization payload:

```php
use TapCompany\LaravelSdk\Data\PaymentSource;

Tap::charges()->create([
    'amount' => 10,
    'currency' => 'KWD',
    'customer' => ['first_name' => 'John', 'email' => 'john@example.com'],
    'source' => PaymentSource::knet(), // or ->all(), ->card(), ->applePay(), ->mada(), ->fawry(), ->stcPay(), ...
    'redirect' => ['url' => route('checkout.callback')],
]);

// A previously saved card or token also has a typed constructor:
PaymentSource::savedCard('card_xxx');
PaymentSource::token('tok_xxx');
```

Available named constructors: `card()`, `all()`, `applePay()`, `googlePay()`, `samsungPay()`, `knet()`, `mada()`, `stcPay()`, `fawry()`, `benefit()`, `benefitPay()`, `qpay()`, `omannet()`, `tabbyInstallment()`, `token(string $id)`, `savedCard(string $id, bool $onFile = true)`, `encryptedCard(string $encrypted, bool $onFile = false)`, or `of(PaymentSourceId|string $id)` for anything else. The full backing list of ids lives in the `TapCompany\LaravelSdk\Enums\PaymentSourceId` enum.

`TapCompany\LaravelSdk\Enums\ChargeStatus` mirrors the `status` values Tap returns on a charge (`CAPTURED`, `DECLINED`, `INITIATED`, ...) with `isSuccessful()`/`isTerminal()` helpers:

```php
use TapCompany\LaravelSdk\Enums\ChargeStatus;

$status = ChargeStatus::from($charge['status']);

if ($status->isSuccessful()) {
    // ...
}
```

## Authorize and capture

```php
$auth = Tap::authorizations()->create([
    'amount' => 25,
    'currency' => 'SAR',
    'customer' => ['first_name' => 'Jane', 'email' => 'jane@example.com'],
    'source' => ['id' => 'src_card'],
    'redirect' => ['url' => route('checkout.callback')],
]);

// Later: capture authorized funds
$charge = Tap::authorizations()->capture($auth->id(), [
    'amount' => 25,
    'currency' => 'SAR',
    'customer' => ['id' => $auth->customer['id']],
]);
```

## Refunds

```php
$refund = Tap::refunds()->create([
    'charge_id' => 'chg_xxx',
    'amount' => 10,
    'currency' => 'KWD',
    'reason' => 'requested_by_customer',
]);
```

## Customers, tokens, and cards

```php
$customer = Tap::customers()->create([
    'first_name' => 'John',
    'email' => 'john@example.com',
]);

$token = Tap::tokens()->createFromSavedCard([
    'saved_card' => [
        'card_id' => 'card_xxx',
        'customer_id' => $customer->id(),
    ],
]);

$cards = Tap::cards()->list($customer->id());
```

Also available: `createEncrypted()`, `createApplePay()`, `createSamsungPay()`, `createNetworkToken()`, `cards()->verify()`.

## Invoices and intents (POS)

```php
$invoice = Tap::invoices()->create([/* ... */]);

$intent = Tap::intents()->create([/* POS payload */]);
Tap::intents()->cancel($intent->id());
```

## Marketplace / Connect

```php
$lead = Tap::leads()->create([/* merchant lead */]);
$connect = Tap::connect()->createUrl($lead->id());

$business = Tap::businesses()->create([/* ... */]);
$merchant = Tap::merchants()->create(['business_id' => $business->id()]);
$destination = Tap::destinations()->retrieve('dest_xxx');
```

Retailer helpers: `leads()->createRetailer()`, `updateRetailer()`, `convertToRetailer()`.

## Files, payouts, disputes

```php
Tap::files()->create(
    ['purpose' => 'identity_document'],
    ['path' => storage_path('app/kyc.pdf'), 'name' => 'file', 'filename' => 'kyc.pdf'],
);

$payout = Tap::payouts()->retrieve('pay_xxx');
$csv = Tap::charges()->download(['period' => [/* ... */]]);
$zip = Tap::payouts()->download([/* ... */]);
$disputes = Tap::disputes()->download([/* ... */]);
```

## Webhooks

Enable the package route with `TAP_WEBHOOK_ENABLED=true` (default path `/tap/webhook`). Full setup — configuration, registering `post.url` with Tap, events, and a custom controller — is in [`docs/webhooks.md`](docs/webhooks.md).

The controller validates Tap’s `hashstring` HMAC and dispatches:

- `TapCompany\LaravelSdk\Events\TapWebhookReceived`
- `ChargeUpdated` / `AuthorizeUpdated` / `RefundUpdated` / `InvoiceUpdated` / `PayoutUpdated`

```php
use TapCompany\LaravelSdk\Events\ChargeUpdated;

Event::listen(ChargeUpdated::class, function (ChargeUpdated $event): void {
    $charge = $event->payload;
    // sync order from $charge->id(), $charge['status'], etc.
});
```

Manual verification:

```php
Tap::webhooks()->validateOrFail($request->all(), $request->header('hashstring'));
```

## Available resources

| Accessor | Purpose |
|----------|---------|
| `Tap::charges()` | Create, retrieve, update, list, download |
| `Tap::authorizations()` | Authorize, update, capture, download |
| `Tap::refunds()` | Refunds |
| `Tap::customers()` | Customer CRUD |
| `Tap::tokens()` | Payment tokens |
| `Tap::cards()` | Saved cards + verify |
| `Tap::invoices()` | Invoices |
| `Tap::intents()` | POS intents |
| `Tap::payouts()` | Settlements |
| `Tap::leads()` | Marketplace leads |
| `Tap::connect()` | Connect onboarding URL |
| `Tap::businesses()` | Marketplace businesses |
| `Tap::merchants()` | Sub-merchants |
| `Tap::destinations()` | Split destinations |
| `Tap::files()` | File uploads |
| `Tap::disputes()` | Dispute downloads |

## Testing

```bash
composer install
composer test
```

Use [Tap test cards](https://developers.tap.company/reference/testing-cards.md) with `sk_test_*` keys.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for Conventional Commits, PR titles, and the test workflow.

## Releasing / Deploy

This library is published to Packagist as `m0d1xd/tap-company-sdk`. Versions are cut automatically from Conventional Commits on `main` via release-please; each GitHub Release triggers a Packagist sync workflow.

**Integrate Packagist with GitHub Actions:** add `PACKAGIST_USERNAME` and `PACKAGIST_TOKEN` secrets, then follow **[docs/deploy.md](docs/deploy.md)**.

## License

MIT
