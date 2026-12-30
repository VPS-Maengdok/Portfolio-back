<?php

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Finder\Finder;

#[Group('database')]
final class QuoteStoresNoClientAddressTest extends DatabaseTestCase
{
    private const ADDRESS = '203.0.113.77';

    private function token(): string
    {
        $secret = static::getContainer()->getParameter('kernel.secret');
        $payload = (time() - 10) . '.' . bin2hex(random_bytes(8));
        $key = hash_hmac('sha256', 'quote-form-token', $secret, true);

        return $payload . '.' . hash_hmac('sha256', $payload, $key);
    }

    public function testQuoteTableHasNoColumnForTheClientAddress(): void
    {
        $columns = $this->em->getConnection()->fetchFirstColumn("SELECT column_name FROM information_schema.columns WHERE table_name = 'quote'");

        self::assertNotEmpty($columns);
        foreach ($columns as $column) {
            self::assertDoesNotMatchRegularExpression('/(^|_)(ip|address|addr|fingerprint)(_|$)/', $column);
        }
    }

    public function testASavedRequestHoldsNeitherTheAddressNorItsHash(): void
    {
        $this->em->getConnection()->executeStatement('DELETE FROM quote');
        $this->client->setServerParameter('REMOTE_ADDR', self::ADDRESS);
        $this->client->request('POST', '/quotes', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'type' => 'question',
            'name' => 'Example Name',
            'email' => 'example@example.com',
            'message' => 'Example question',
            'locale' => 'en',
            'consent' => true,
            'consentVersion' => 'example-v1',
            'formToken' => $this->token(),
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(201);
        $row = json_encode($this->em->getConnection()->fetchAssociative('SELECT * FROM quote'));
        $secret = static::getContainer()->getParameter('kernel.secret');
        $hash = hash_hmac('sha256', self::ADDRESS, hash_hmac('sha256', 'client-fingerprint', $secret, true));

        self::assertStringNotContainsString(self::ADDRESS, $row);
        self::assertStringNotContainsString($hash, $row);
        self::assertStringNotContainsString(self::ADDRESS, (string) $this->client->getResponse()->getContent());
    }

    public function testTheClientAddressIsOnlyReadToBuildTheRateLimitFingerprint(): void
    {
        $files = [];
        foreach ((new Finder())->files()->in(__DIR__ . '/../../src')->name('*.php') as $file) {
            if (preg_match('/getClientIp|REMOTE_ADDR|->getClientIps/', $file->getContents()) === 1) {
                $files[] = $file->getFilename();
            }
        }

        self::assertSame(['ClientFingerprint.php'], $files);
    }
}
