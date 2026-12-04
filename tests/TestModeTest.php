<?php

declare(strict_types=1);

namespace TapCompany\LaravelSdk\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use TapCompany\LaravelSdk\Exceptions\TapException;
use TapCompany\LaravelSdk\Facades\Tap;
use TapCompany\LaravelSdk\Webhooks\SignatureValidator;

class TestModeTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('tap.secret_key', 'sk_live_example');
        $app['config']->set('tap.public_key', 'pk_live_example');
        $app['config']->set('tap.secret_key_test', 'sk_test_example');
        $app['config']->set('tap.public_key_test', 'pk_test_example');
        $app['config']->set('tap.merchant_id_test', 'test_merchant');
    }

    /**
     * @return array<string, mixed>
     */
    protected function chargePayload(): array
    {
        return [
            'amount' => 1,
            'currency' => 'KWD',
            'customer' => ['first_name' => 'Test'],
            'source' => ['id' => 'src_all'],
            'redirect' => ['url' => 'https://example.com/callback'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function webhookPayload(): array
    {
        return [
            'id' => 'chg_1',
            'object' => 'charge',
            'amount' => 1,
            'currency' => 'SAR',
            'status' => 'CAPTURED',
            'reference' => ['gateway' => 'gw_1', 'payment' => 'pay_1'],
            'transaction' => ['created' => '1698392202943'],
        ];
    }

    public function test_live_credentials_are_used_by_default(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.tap.company/v2/charges*' => Http::response(['id' => 'chg_1', 'object' => 'charge'])]);

        Tap::charges()->create($this->chargePayload());

        $this->assertFalse(Tap::isTestMode());
        $this->assertSame('pk_live_example', Tap::publicKey());
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer sk_live_example')
            && $request['merchant']['id'] === '599424');
    }

    public function test_runtime_toggle_switches_to_test_credentials(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.tap.company/v2/charges*' => Http::response(['id' => 'chg_1', 'object' => 'charge'])]);

        Tap::testMode();
        Tap::charges()->create($this->chargePayload());

        $this->assertTrue(Tap::isTestMode());
        $this->assertSame('pk_test_example', Tap::publicKey());
        $this->assertSame('test_merchant', Tap::merchantId());
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer sk_test_example')
            && $request['merchant']['id'] === 'test_merchant');
    }

    public function test_runtime_toggle_can_switch_back_to_live(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.tap.company/v2/charges*' => Http::response(['id' => 'chg_1', 'object' => 'charge'])]);

        Tap::testMode();
        Tap::testMode(false);
        Tap::charges()->create($this->chargePayload());

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer sk_live_example'));
    }

    public function test_configure_can_enable_test_mode(): void
    {
        Tap::configure(['test_mode' => true]);

        $this->assertTrue(Tap::isTestMode());
        $this->assertSame('sk_test_example', Tap::client()->activeSecretKey());
    }

    public function test_test_mode_without_test_merchant_does_not_attach_live_merchant(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.tap.company/v2/charges*' => Http::response(['id' => 'chg_1', 'object' => 'charge'])]);

        config(['tap.merchant_id_test' => null]);
        Tap::testMode();
        Tap::charges()->create($this->chargePayload());

        Http::assertSent(fn (Request $request): bool => ! isset($request['merchant']));
    }

    public function test_test_mode_without_test_secret_throws_and_never_uses_live_key(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        config(['tap.secret_key_test' => null]);
        $this->app->forgetInstance(\TapCompany\LaravelSdk\Http\TapHttpClient::class);
        $this->app->forgetInstance(\TapCompany\LaravelSdk\Tap::class);
        Tap::clearResolvedInstances();

        Tap::testMode();

        try {
            Tap::charges()->create($this->chargePayload());
            $this->fail('Expected TapException');
        } catch (TapException $exception) {
            $this->assertStringContainsString('TAP_SECRET_KEY_TEST', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_signature_validator_accepts_live_or_test_key(): void
    {
        $payload = $this->webhookPayload();
        $validator = new SignatureValidator('sk_live_example', 'sk_test_example');

        $this->assertTrue($validator->isValid($payload, $validator->compute($payload, 'sk_live_example')));
        $this->assertTrue($validator->isValid($payload, $validator->compute($payload, 'sk_test_example')));
        $this->assertFalse($validator->isValid($payload, $validator->compute($payload, 'sk_other')));
    }

    public function test_webhook_endpoint_accepts_test_signed_webhook(): void
    {
        $payload = $this->webhookPayload();
        $hash = Tap::webhooks()->compute($payload, 'sk_test_example');

        $this->postJson('/tap/webhook', $payload, ['hashstring' => $hash])
            ->assertOk()
            ->assertJson(['received' => true]);
    }

    public function test_webhook_endpoint_rejects_unknown_key_signature(): void
    {
        $payload = $this->webhookPayload();
        $hash = Tap::webhooks()->compute($payload, 'sk_other');

        $this->postJson('/tap/webhook', $payload, ['hashstring' => $hash])->assertStatus(400);
    }
}
