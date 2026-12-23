<?php

namespace App\Tests\Service;

use App\Service\Quote\FormTokenService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class FormTokenServiceTest extends TestCase
{
    private const SECRET = 'example-secret';

    private function service(MockClock $clock, string $secret = self::SECRET): FormTokenService
    {
        return new FormTokenService($clock, $secret);
    }

    private function expectKey(string $key, callable $call): void
    {
        try {
            $call();
            self::fail('Expected an exception');
        } catch (UnprocessableEntityHttpException $exception) {
            self::assertSame($key, $exception->getMessage());
        }
    }

    public function testTokenIsAcceptedWithinTheWindow(): void
    {
        $clock = new MockClock('2026-01-01 10:00:00 UTC');
        $service = $this->service($clock);
        $token = $service->issue()['token'];

        foreach ([3, 60, 7200] as $seconds) {
            $clock->modify('2026-01-01 10:00:00 UTC');
            $clock->sleep($seconds);
            $service->assertValid($token);
        }

        $this->expectNotToPerformAssertions();
    }

    public function testTokenIsRefusedTooEarly(): void
    {
        $clock = new MockClock('2026-01-01 10:00:00 UTC');
        $service = $this->service($clock);
        $token = $service->issue()['token'];

        $this->expectKey('quote.token_too_early', fn () => $service->assertValid($token));
        $clock->sleep(2);
        $this->expectKey('quote.token_too_early', fn () => $service->assertValid($token));
    }

    public function testTokenIsRefusedOnceExpired(): void
    {
        $clock = new MockClock('2026-01-01 10:00:00 UTC');
        $service = $this->service($clock);
        $token = $service->issue()['token'];
        $clock->sleep(7201);

        $this->expectKey('quote.token_expired', fn () => $service->assertValid($token));
    }

    public function testTamperedTokenIsRefused(): void
    {
        $clock = new MockClock('2026-01-01 10:00:00 UTC');
        $service = $this->service($clock);
        $token = $service->issue()['token'];
        $clock->sleep(10);
        [$issuedAt, $nonce, $signature] = explode('.', $token);

        $this->expectKey('quote.token_invalid', fn () => $service->assertValid(($issuedAt - 1000) . '.' . $nonce . '.' . $signature));
        $this->expectKey('quote.token_invalid', fn () => $service->assertValid($issuedAt . '.' . $nonce . '.' . strrev($signature)));
        $this->expectKey('quote.token_invalid', fn () => $service->assertValid($issuedAt . '.' . $nonce));
    }

    public function testTokenSignedWithAnotherSecretIsRefused(): void
    {
        $clock = new MockClock('2026-01-01 10:00:00 UTC');
        $token = $this->service($clock, 'another-secret')->issue()['token'];
        $clock->sleep(10);

        $this->expectKey('quote.token_invalid', fn () => $this->service($clock)->assertValid($token));
    }

    public function testMissingOrGarbageTokenIsRefused(): void
    {
        $service = $this->service(new MockClock('2026-01-01 10:00:00 UTC'));

        foreach ([null, '', 'garbage', '1.2.3', '....'] as $value) {
            $this->expectKey('quote.token_invalid', fn () => $service->assertValid($value));
        }
    }

    public function testExpiresAtIsTwoHoursAfterIssue(): void
    {
        $issued = $this->service(new MockClock('2026-01-01 10:00:00 UTC'))->issue();

        self::assertSame('2026-01-01T12:00:00+00:00', $issued['expiresAt']);
        self::assertNotSame($issued['token'], $this->service(new MockClock('2026-01-01 10:00:00 UTC'))->issue()['token']);
    }
}
