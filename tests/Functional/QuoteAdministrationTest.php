<?php

namespace App\Tests\Functional;

use App\Entity\Quote;
use App\Enum\QuoteStatus;
use App\Enum\QuoteType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Yaml\Yaml;

#[Group('database')]
final class QuoteAdministrationTest extends DatabaseTestCase
{
    private function quote(QuoteType $type, string $createdAt, ?QuoteStatus $status = null): Quote
    {
        $quote = new Quote($type, 'Example ' . bin2hex(random_bytes(3)), 'example@example.com', 'Example message', 'en', 'example-v1', new \DateTimeImmutable($createdAt));

        if ($type === QuoteType::Detailed) {
            $quote->setSnapshot(['lines' => [['code' => 'example-type']]], ['currency' => 'EUR', 'low' => 1000, 'high' => 2000, 'catalogHash' => 'example-hash']);
        }

        if ($status !== null) {
            $quote->setStatus($status);
        }

        $this->em->persist($quote);
        $this->em->flush();
        $this->em->clear();

        return $quote;
    }

    private function request(string $method, string $uri, ?array $body = null, ?array $headers = null): void
    {
        $this->client->request($method, $uri, server: ($headers ?? $this->adminHeaders()) + ['CONTENT_TYPE' => 'application/json'], content: $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR));
    }

    private function reset(): void
    {
        $this->em->getConnection()->executeStatement('DELETE FROM quote');
    }

    public function testListIsSortedByCreationDateDescendingByDefault(): void
    {
        $this->reset();
        $old = $this->quote(QuoteType::Question, '2026-01-01T00:00:00+00:00');
        $new = $this->quote(QuoteType::Detailed, '2026-03-01T00:00:00+00:00');

        $this->request('GET', '/quotes');

        self::assertResponseStatusCodeSame(200);
        $body = $this->json();
        self::assertSame(200, $body['request']['code']);
        self::assertSame([$new->getReference(), $old->getReference()], array_column($body['data']['items'], 'reference'));
        self::assertSame(['page' => 1, 'limit' => 20, 'total' => 2, 'pages' => 1], $body['data']['pagination']);
        self::assertArrayNotHasKey('email', $body['data']['items'][0]);
    }

    public function testListCanBeSortedAscending(): void
    {
        $this->reset();
        $old = $this->quote(QuoteType::Question, '2026-01-01T00:00:00+00:00');
        $new = $this->quote(QuoteType::Question, '2026-03-01T00:00:00+00:00');

        $this->request('GET', '/quotes?sort=createdAt&order=asc');

        self::assertSame([$old->getReference(), $new->getReference()], array_column($this->json()['data']['items'], 'reference'));
    }

    public function testListFiltersByType(): void
    {
        $this->reset();
        $this->quote(QuoteType::Question, '2026-01-01T00:00:00+00:00');
        $detailed = $this->quote(QuoteType::Detailed, '2026-01-02T00:00:00+00:00');

        $this->request('GET', '/quotes?type=detailed');

        $items = $this->json()['data']['items'];
        self::assertSame([$detailed->getReference()], array_column($items, 'reference'));
        self::assertSame(1000, $items[0]['estimateLow']);
    }

    public function testListFiltersByStatus(): void
    {
        $this->reset();
        $this->quote(QuoteType::Question, '2026-01-01T00:00:00+00:00');
        $declined = $this->quote(QuoteType::Question, '2026-01-02T00:00:00+00:00', QuoteStatus::Declined);

        $this->request('GET', '/quotes?status=declined');

        self::assertSame([$declined->getReference()], array_column($this->json()['data']['items'], 'reference'));
    }

    public function testListIsPaginated(): void
    {
        $this->reset();
        $references = [];
        for ($day = 1; $day <= 5; ++$day) {
            $references[] = $this->quote(QuoteType::Question, sprintf('2026-01-0%dT00:00:00+00:00', $day))->getReference();
        }
        $references = array_reverse($references);

        $this->request('GET', '/quotes?page=2&limit=2');

        $data = $this->json()['data'];
        self::assertSame(array_slice($references, 2, 2), array_column($data['items'], 'reference'));
        self::assertSame(['page' => 2, 'limit' => 2, 'total' => 5, 'pages' => 3], $data['pagination']);

        $this->request('GET', '/quotes?page=9&limit=2');
        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->json()['data']['items']);
    }

    public function testEmptyListHasZeroPages(): void
    {
        $this->reset();

        $this->request('GET', '/quotes');

        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->json()['data']['items']);
        self::assertSame(['page' => 1, 'limit' => 20, 'total' => 0, 'pages' => 0], $this->json()['data']['pagination']);
    }

    public function testChangingToTheCurrentStatusIsAConflictForEveryStatus(): void
    {
        foreach (QuoteStatus::cases() as $status) {
            $quote = $this->quote(QuoteType::Question, '2026-01-01T00:00:00+00:00', $status);

            $this->request('PUT', '/quotes/' . $quote->getReference() . '/status', ['status' => $status->value]);

            self::assertResponseStatusCodeSame(409, $status->value);
            self::assertSame('quote.status.transition_invalid', $this->json()['request']['key']);
        }
    }

    public static function invalidQueries(): iterable
    {
        yield ['page=0', 'quote.query.invalid_page'];
        yield ['page=abc', 'quote.query.invalid_page'];
        yield ['page=10001', 'quote.query.invalid_page'];
        yield ['limit=101', 'quote.query.invalid_limit'];
        yield ['limit=0', 'quote.query.invalid_limit'];
        yield ['type=other', 'quote.query.invalid_type'];
        yield ['status=other', 'quote.query.invalid_status'];
        yield ['sort=email', 'quote.query.invalid_sort'];
        yield ['order=sideways', 'quote.query.invalid_order'];
    }

    #[DataProvider('invalidQueries')]
    public function testInvalidListQueryIsABadRequestWithAStableKey(string $query, string $key): void
    {
        $this->request('GET', '/quotes?' . $query);

        self::assertResponseStatusCodeSame(400);
        self::assertSame($key, $this->json()['request']['key']);
    }

    public function testDetailsExposeTheOptionsThePriceAndTheRetentionDates(): void
    {
        $quote = $this->quote(QuoteType::Detailed, '2026-01-01T00:00:00+00:00');

        $this->request('GET', '/quotes/' . $quote->getReference());

        self::assertResponseStatusCodeSame(200);
        $data = $this->json()['data'];
        self::assertSame($quote->getReference(), $data['reference']);
        self::assertSame('example@example.com', $data['email']);
        self::assertSame([['code' => 'example-type']], $data['selection']['lines']);
        self::assertSame(['currency' => 'EUR', 'low' => 1000, 'high' => 2000], $data['estimate']);
        self::assertSame('2026-01-01T00:00:00+00:00', $data['createdAt']);
        self::assertSame('2026-01-01T00:00:00+00:00', $data['lastExchangeAt']);
        self::assertSame('2028-01-01T00:00:00+00:00', $data['purgeAfter']);
        self::assertSame(['in_progress', 'declined'], $data['allowedStatuses']);
        self::assertArrayNotHasKey('id', $data);
        self::assertArrayNotHasKey('ipHash', $data);
    }

    public function testUnknownQuoteIsARealNotFound(): void
    {
        $this->request('GET', '/quotes/' . str_repeat('a', 32));
        self::assertResponseStatusCodeSame(404);
        self::assertSame('quote.not_found', $this->json()['request']['key']);

        $this->request('PUT', '/quotes/' . str_repeat('a', 32) . '/status', ['status' => 'in_progress']);
        self::assertResponseStatusCodeSame(404);
        self::assertSame('quote.not_found', $this->json()['request']['key']);
    }

    public function testValidStatusChangeIsSavedAndReturned(): void
    {
        $quote = $this->quote(QuoteType::Question, '2026-01-01T00:00:00+00:00');

        $this->request('PUT', '/quotes/' . $quote->getReference() . '/status', ['status' => 'in_progress']);

        self::assertResponseStatusCodeSame(200);
        $body = $this->json();
        self::assertSame('success.updated', $body['request']['key']);
        self::assertSame('in_progress', $body['data']['status']);
        self::assertSame(['replied', 'accepted', 'declined'], $body['data']['allowedStatuses']);
        self::assertSame('in_progress', $this->em->getConnection()->fetchOne('SELECT status FROM quote WHERE reference = ?', [$quote->getReference()]));
    }

    public static function statusTargets(): iterable
    {
        yield 'in progress keeps the dates' => ['new', 'in_progress', false];
        yield 'replied moves the dates' => ['in_progress', 'replied', true];
        yield 'accepted moves the dates' => ['replied', 'accepted', true];
        yield 'declined moves the dates' => ['new', 'declined', true];
    }

    #[DataProvider('statusTargets')]
    public function testRetentionDatesFollowTheTargetStatus(string $from, string $to, bool $movesDates): void
    {
        $quote = $this->quote(QuoteType::Question, '2026-01-01T00:00:00+00:00', QuoteStatus::from($from));
        $before = time();

        $this->request('PUT', '/quotes/' . $quote->getReference() . '/status', ['status' => $to]);

        self::assertResponseStatusCodeSame(200);
        $data = $this->json()['data'];
        $lastExchange = new \DateTimeImmutable($data['lastExchangeAt']);
        $purgeAfter = new \DateTimeImmutable($data['purgeAfter']);

        if ($movesDates) {
            self::assertEqualsWithDelta($before, $lastExchange->getTimestamp(), 10);
            self::assertSame($lastExchange->add(new \DateInterval(Quote::PURGE_INTERVAL))->getTimestamp(), $purgeAfter->getTimestamp());
        } else {
            self::assertSame('2026-01-01T00:00:00+00:00', $data['lastExchangeAt']);
            self::assertSame('2028-01-01T00:00:00+00:00', $data['purgeAfter']);
        }
        self::assertSame('2026-01-01T00:00:00+00:00', $data['createdAt']);

        $stored = $this->em->getConnection()->fetchAssociative('SELECT last_exchange_at, purge_after FROM quote WHERE reference = ?', [$quote->getReference()]);
        self::assertSame($lastExchange->getTimestamp(), (new \DateTimeImmutable($stored['last_exchange_at'], new \DateTimeZone('UTC')))->getTimestamp());
        self::assertSame($purgeAfter->getTimestamp(), (new \DateTimeImmutable($stored['purge_after'], new \DateTimeZone('UTC')))->getTimestamp());
    }

    public function testRefusedTransitionLeavesEveryDateAndTheStatusUntouched(): void
    {
        $quote = $this->quote(QuoteType::Question, '2026-01-01T00:00:00+00:00');
        $query = 'SELECT status, last_exchange_at, purge_after FROM quote WHERE reference = ?';
        $before = $this->em->getConnection()->fetchAssociative($query, [$quote->getReference()]);

        foreach (['replied', 'accepted', 'new'] as $target) {
            $this->request('PUT', '/quotes/' . $quote->getReference() . '/status', ['status' => $target]);
            self::assertResponseStatusCodeSame(409);
        }

        self::assertSame($before, $this->em->getConnection()->fetchAssociative($query, [$quote->getReference()]));
    }

    public function testInvalidTransitionIsAConflictWithAStableKey(): void
    {
        $quote = $this->quote(QuoteType::Question, '2026-01-01T00:00:00+00:00');

        $this->request('PUT', '/quotes/' . $quote->getReference() . '/status', ['status' => 'accepted']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('quote.status.transition_invalid', $this->json()['request']['key']);
        self::assertSame('new', $this->em->getConnection()->fetchOne('SELECT status FROM quote WHERE reference = ?', [$quote->getReference()]));
    }

    public function testChangingToTheCurrentStatusIsRefused(): void
    {
        $quote = $this->quote(QuoteType::Question, '2026-01-01T00:00:00+00:00', QuoteStatus::Accepted);

        $this->request('PUT', '/quotes/' . $quote->getReference() . '/status', ['status' => 'accepted']);

        self::assertResponseStatusCodeSame(409);
    }

    public function testUnknownStatusAndUnknownFieldsAreValidationErrors(): void
    {
        $quote = $this->quote(QuoteType::Question, '2026-01-01T00:00:00+00:00');

        $this->request('PUT', '/quotes/' . $quote->getReference() . '/status', ['status' => 'archived']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('error.validation_failed', $this->json()['request']['key']);
        self::assertSame('status', $this->json()['data']['violations'][0]['path']);

        $this->request('PUT', '/quotes/' . $quote->getReference() . '/status', ['status' => 'in_progress', 'name' => 'x']);
        self::assertResponseStatusCodeSame(422);

        $this->request('PUT', '/quotes/' . $quote->getReference() . '/status', []);
        self::assertResponseStatusCodeSame(422);
    }

    public function testAccessWithoutTokenIsUnauthorized(): void
    {
        $quote = $this->quote(QuoteType::Question, '2026-01-01T00:00:00+00:00');
        $none = ['CONTENT_TYPE' => 'application/json'];
        $status = '/quotes/' . $quote->getReference() . '/status';

        foreach ([['GET', '/quotes'], ['HEAD', '/quotes'], ['GET', '/quotes/' . $quote->getReference()], ['HEAD', '/quotes/' . $quote->getReference()], ['PUT', $status]] as [$method, $uri]) {
            $this->request($method, $uri, ['status' => 'in_progress'], $none);
            self::assertResponseStatusCodeSame(401, $method . ' ' . $uri);
            if ($method !== 'HEAD') {
                self::assertSame('error.unauthorized', $this->json()['request']['key']);
            }
        }
        self::assertSame('new', $this->em->getConnection()->fetchOne('SELECT status FROM quote WHERE reference = ?', [$quote->getReference()]));
    }

    public function testMethodsWithoutARouteAreRefusedByTheRouterBeforeTheFirewall(): void
    {
        $quote = $this->quote(QuoteType::Question, '2026-01-01T00:00:00+00:00');
        $none = ['CONTENT_TYPE' => 'application/json'];
        $admin = ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->createToken(['ROLE_ADMIN'])];
        $uris = ['/quotes', '/quotes/' . $quote->getReference(), '/quotes/' . $quote->getReference() . '/status', '/quotes/export'];

        foreach (['PATCH'] as $method) {
            foreach ($uris as $uri) {
                $this->request($method, $uri, null, $none);
                self::assertContains($this->client->getResponse()->getStatusCode(), [401, 405], $method . ' ' . $uri);
                self::assertNotSame(200, $this->client->getResponse()->getStatusCode());
                $this->request($method, $uri, null, $admin);
                self::assertContains($this->client->getResponse()->getStatusCode(), [404, 405], $method . ' ' . $uri);
            }
        }
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM quote WHERE reference = ?', [$quote->getReference()]));
    }

    public function testPlainOptionsRequestsNeverExposeQuotes(): void
    {
        $quote = $this->quote(QuoteType::Question, '2026-01-01T00:00:00+00:00');

        foreach (['/quotes', '/quotes/' . $quote->getReference()] as $uri) {
            $this->request('OPTIONS', $uri, null, ['CONTENT_TYPE' => 'application/json']);
            self::assertContains($this->client->getResponse()->getStatusCode(), [401, 405], $uri);
        }
    }

    public function testAdministrationRuleHasNoMethodFilterAndFollowsTheOpenCreationRule(): void
    {
        $rules = Yaml::parseFile(__DIR__ . '/../../config/packages/security.yaml')['security']['access_control'];
        $paths = array_column($rules, 'path');
        $open = array_search('^/quotes(/estimate|/token)?$', $paths, true);
        $closed = array_search('^/quotes', $paths, true);

        self::assertIsInt($open);
        self::assertIsInt($closed);
        self::assertLessThan($closed, $open);
        self::assertSame(['POST'], $rules[$open]['methods']);
        self::assertSame('PUBLIC_ACCESS', $rules[$open]['roles']);
        self::assertArrayNotHasKey('methods', $rules[$closed]);
        self::assertSame('ROLE_ADMIN', $rules[$closed]['roles']);
    }

    public function testHeadWithoutTheAdministratorRoleIsForbidden(): void
    {
        $quote = $this->quote(QuoteType::Question, '2026-01-01T00:00:00+00:00');
        $user = ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->createToken(['ROLE_USER'])];

        foreach (['/quotes', '/quotes/' . $quote->getReference()] as $uri) {
            $this->request('HEAD', $uri, null, $user);
            self::assertResponseStatusCodeSame(403, $uri);
        }
    }

    public function testPublicCreationRoutesStayOpen(): void
    {
        $this->client->request('POST', '/quotes/token');
        self::assertResponseStatusCodeSame(200);

        $this->client->request('POST', '/quotes/estimate', server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
        self::assertResponseStatusCodeSame(422);

        $this->client->request('POST', '/quotes', server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
        self::assertResponseStatusCodeSame(422);
    }

    public function testInvalidExpiredAndNonAdminTokensAreRefused(): void
    {
        $quote = $this->quote(QuoteType::Question, '2026-01-01T00:00:00+00:00');

        $this->request('GET', '/quotes', headers: ['HTTP_AUTHORIZATION' => 'Bearer ' . str_repeat('0', 64)]);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('auth.invalid_token', $this->json()['request']['key']);

        $this->request('GET', '/quotes', headers: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->createToken(['ROLE_ADMIN'], '-1 day')]);
        self::assertResponseStatusCodeSame(401);

        $this->request('GET', '/quotes/' . $quote->getReference(), headers: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->createToken(['ROLE_USER'])]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('error.forbidden', $this->json()['request']['key']);

        $this->request('PUT', '/quotes/' . $quote->getReference() . '/status', ['status' => 'in_progress'], ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->createToken(['ROLE_USER'])]);
        self::assertResponseStatusCodeSame(403);
    }
}
