<?php

declare(strict_types=1);

namespace TapCompany\LaravelSdk\Support;

/**
 * Resolves the Tap credentials for the current mode (live or test).
 *
 * In test mode only the *_test values are returned; there is deliberately
 * no fallback to the live keys.
 */
final class Credentials
{
    public static function isTestMode(): bool
    {
        return (bool) config('tap.test_mode', false);
    }

    public static function secretKey(): ?string
    {
        return self::value('secret_key');
    }

    public static function publicKey(): ?string
    {
        return self::value('public_key');
    }

    public static function merchantId(): ?string
    {
        return self::value('merchant_id');
    }

    private static function value(string $key): ?string
    {
        $value = config('tap.'.$key.(self::isTestMode() ? '_test' : ''));

        return $value === null || $value === '' ? null : (string) $value;
    }
}
