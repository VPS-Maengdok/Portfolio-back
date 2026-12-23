<?php

namespace App\Service\Quote;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class FormTokenService
{
    public const MIN_AGE_SECONDS = 3;
    public const MAX_AGE_SECONDS = 7200;

    public function __construct(
        private readonly ClockInterface $clock,
        #[Autowire('%kernel.secret%')]
        private readonly string $secret
    ) {}

    public function issue(): array
    {
        $issuedAt = $this->clock->now()->getTimestamp();
        $nonce = bin2hex(random_bytes(8));
        $payload = $issuedAt . '.' . $nonce;

        return [
            'token' => $payload . '.' . $this->sign($payload),
            'expiresAt' => (new \DateTimeImmutable('@' . ($issuedAt + self::MAX_AGE_SECONDS)))->format(\DateTimeInterface::ATOM),
        ];
    }

    public function assertValid(?string $token): void
    {
        $parts = explode('.', (string) $token);

        if (count($parts) !== 3 || preg_match('/^[0-9]{1,12}$/', $parts[0]) !== 1 || preg_match('/^[0-9a-f]{16}$/', $parts[1]) !== 1) {
            throw new UnprocessableEntityHttpException('quote.token_invalid');
        }

        if (!hash_equals($this->sign($parts[0] . '.' . $parts[1]), $parts[2])) {
            throw new UnprocessableEntityHttpException('quote.token_invalid');
        }

        $age = $this->clock->now()->getTimestamp() - (int) $parts[0];

        if ($age < self::MIN_AGE_SECONDS) {
            throw new UnprocessableEntityHttpException('quote.token_too_early');
        }

        if ($age > self::MAX_AGE_SECONDS) {
            throw new UnprocessableEntityHttpException('quote.token_expired');
        }
    }

    private function sign(string $payload): string
    {
        $key = hash_hmac('sha256', 'quote-form-token', $this->secret, true);

        return hash_hmac('sha256', $payload, $key);
    }
}
