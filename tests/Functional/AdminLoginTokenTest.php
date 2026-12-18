<?php

namespace App\Tests\Functional;

use App\Entity\AccessToken;
use App\Entity\User;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[Group('database')]
final class AdminLoginTokenTest extends DatabaseTestCase
{
    private const PASSWORD = 'a-long-test-password';

    private function createAdmin(): User
    {
        $user = (new User())
            ->setFirstname('Example')
            ->setLastname('Admin')
            ->setEmail('admin-' . bin2hex(random_bytes(6)) . '@example.test')
            ->setRoles(['ROLE_ADMIN']);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD));
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function login(string $email, string $password): void
    {
        $this->client->request('POST', '/user/login?locale=en', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email, 'password' => $password]));
    }

    public function testLoginReturnsTheEnvelopeWithTheTokenAndItsExpiry(): void
    {
        $user = $this->createAdmin();

        $this->login($user->getEmail(), self::PASSWORD);

        self::assertResponseStatusCodeSame(200);
        $body = $this->json();
        self::assertSame('success', $body['request']['result']);
        self::assertSame(200, $body['request']['code']);
        self::assertSame('auth.logged_in', $body['request']['key']);
        self::assertSame('Successfully logged in.', $body['request']['msg']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $body['data']['token']);
        self::assertNotEmpty($body['data']['expiresAt']);
    }

    public function testLoginResponseIsNotCacheable(): void
    {
        $user = $this->createAdmin();

        $this->login($user->getEmail(), self::PASSWORD);

        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
    }

    public function testOnlyTheHashOfTheTokenIsStored(): void
    {
        $user = $this->createAdmin();
        $this->login($user->getEmail(), self::PASSWORD);
        $rawToken = $this->json()['data']['token'];

        $stored = $this->em->getConnection()->fetchFirstColumn('SELECT token_hash FROM access_token');

        self::assertSame([AccessToken::hash($rawToken)], $stored);
        self::assertNotContains($rawToken, $stored);
    }

    public function testTokenExpiresAfterTheConfiguredValidity(): void
    {
        $user = $this->createAdmin();
        $before = new \DateTimeImmutable();
        $this->login($user->getEmail(), self::PASSWORD);
        $expiresAt = new \DateTimeImmutable($this->json()['data']['expiresAt']);

        $expected = $before->add(new \DateInterval(static::getContainer()->getParameter('app.access_token_ttl')));

        self::assertEqualsWithDelta($expected->getTimestamp(), $expiresAt->getTimestamp(), 5);
    }

    public function testIssuedTokenAuthenticatesRequests(): void
    {
        $user = $this->createAdmin();
        $this->login($user->getEmail(), self::PASSWORD);
        $rawToken = $this->json()['data']['token'];

        $this->client->request('GET', '/user/me?locale=en', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $rawToken]);

        self::assertResponseStatusCodeSame(200);
    }

    public function testExpiredTokenIsRejected(): void
    {
        $rawToken = $this->createToken(['ROLE_ADMIN'], '-1 hour');

        $this->client->request('GET', '/user/me?locale=en', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $rawToken]);

        self::assertResponseStatusCodeSame(401);
        self::assertSame('auth.invalid_token', $this->json()['request']['key']);
    }

    public function testStoredHashIsNotAcceptedAsAToken(): void
    {
        $user = $this->createAdmin();
        $this->login($user->getEmail(), self::PASSWORD);
        $hash = AccessToken::hash($this->json()['data']['token']);

        $this->client->request('GET', '/user/me?locale=en', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $hash]);

        self::assertResponseStatusCodeSame(401);
        self::assertSame('auth.invalid_token', $this->json()['request']['key']);
    }

    public function testWrongPasswordReturnsTheEnvelopeWith401(): void
    {
        $user = $this->createAdmin();

        $this->login($user->getEmail(), 'wrong');

        self::assertResponseStatusCodeSame(401);
        self::assertSame('auth.invalid_credentials', $this->json()['request']['key']);
    }
}
