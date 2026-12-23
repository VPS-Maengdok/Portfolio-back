<?php

namespace App\Tests\Service;

use App\Service\Shared\ClientFingerprint;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ClientFingerprintTest extends TestCase
{
    private function request(string $ip): Request
    {
        return Request::create('/', 'POST', server: ['REMOTE_ADDR' => $ip]);
    }

    public function testFingerprintIsStableAndDoesNotContainTheAddress(): void
    {
        $fingerprint = new ClientFingerprint('example-secret');
        $value = $fingerprint->of($this->request('203.0.113.7'));

        self::assertSame($value, $fingerprint->of($this->request('203.0.113.7')));
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $value);
        self::assertNotSame($value, $fingerprint->of($this->request('203.0.113.8')));
    }

    public function testFingerprintDependsOnTheSecret(): void
    {
        $request = $this->request('203.0.113.7');

        self::assertNotSame((new ClientFingerprint('one'))->of($request), (new ClientFingerprint('two'))->of($request));
    }
}
