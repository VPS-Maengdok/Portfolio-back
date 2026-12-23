<?php

namespace App\Service\Shared;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;

final class ClientFingerprint
{
    public function __construct(
        #[Autowire('%kernel.secret%')]
        private readonly string $secret
    ) {}

    public function of(Request $request): string
    {
        $key = hash_hmac('sha256', 'client-fingerprint', $this->secret, true);

        return hash_hmac('sha256', (string) $request->getClientIp(), $key);
    }
}
