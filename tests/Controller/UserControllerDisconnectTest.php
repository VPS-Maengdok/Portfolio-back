<?php

namespace App\Tests\Controller;

use App\Controller\UserController;
use App\Entity\AccessToken;
use App\Entity\User;
use App\Repository\AccessTokenRepository;
use App\Serializer\UserSerializer;
use App\Service\Shared\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Translation\Translator;

final class UserControllerDisconnectTest extends TestCase
{
    private EntityManagerInterface&MockObject $em;
    private AccessTokenRepository&MockObject $tokens;
    private TokenStorage $tokenStorage;
    private User $user;
    private UserController $controller;

    protected function setUp(): void
    {
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->tokens = $this->createMock(AccessTokenRepository::class);
        $this->tokenStorage = new TokenStorage();
        $this->user = (new User())->setEmail('admin@example.test');

        $this->controller = new UserController(
            new ApiResponseService(new RequestStack(), new Translator('fr'), 'prod'),
            new UserSerializer(),
            $this->em,
            $this->tokens,
        );
        $this->controller->setContainer(new ServiceLocator([
            'security.token_storage' => fn () => $this->tokenStorage,
        ]));
    }

    private function authenticate(User $user): void
    {
        $this->tokenStorage->setToken(new UsernamePasswordToken($user, 'api', $user->getRoles()));
    }

    private function request(?string $authorization): Request
    {
        $request = Request::create('/user/disconnect', 'POST');
        if ($authorization !== null) {
            $request->headers->set('Authorization', $authorization);
        }

        return $request;
    }

    private function tokenOwnedBy(User $user): AccessToken
    {
        return (new AccessToken())->setTokenHash(AccessToken::hash('abc123'))->setUser($user);
    }

    public function testDisconnectRemovesTheCurrentToken(): void
    {
        $this->authenticate($this->user);
        $token = $this->tokenOwnedBy($this->user);
        $this->tokens->method('findByRawToken')->with('abc123')->willReturn($token);
        $this->em->expects(self::once())->method('remove')->with($token);
        $this->em->expects(self::once())->method('flush');

        $response = $this->controller->disconnect($this->request('Bearer abc123'));
        $body = json_decode($response->getContent(), true);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('success', $body['request']['result']);
        self::assertSame('auth.disconnected', $body['request']['key']);
    }

    public function testMissingAuthorizationHeaderIsRejected(): void
    {
        $this->authenticate($this->user);
        $this->em->expects(self::never())->method('remove');

        try {
            $this->controller->disconnect($this->request(null));
            self::fail('An exception was expected.');
        } catch (UnauthorizedHttpException $exception) {
            self::assertSame('auth.missing_token', $exception->getMessage());
            self::assertSame(401, $exception->getStatusCode());
            self::assertSame('Bearer', $exception->getHeaders()['WWW-Authenticate']);
        }
    }

    public function testNonBearerHeaderIsRejected(): void
    {
        $this->authenticate($this->user);

        $this->expectException(UnauthorizedHttpException::class);
        $this->expectExceptionMessage('auth.missing_token');

        $this->controller->disconnect($this->request('Basic abc123'));
    }

    public function testUnknownTokenIsRejected(): void
    {
        $this->authenticate($this->user);
        $this->tokens->method('findByRawToken')->willReturn(null);
        $this->em->expects(self::never())->method('remove');

        $this->expectException(UnauthorizedHttpException::class);
        $this->expectExceptionMessage('auth.invalid_token');

        $this->controller->disconnect($this->request('Bearer unknown'));
    }

    public function testTokenOfAnotherUserIsRejected(): void
    {
        $this->authenticate($this->user);
        $other = (new User())->setEmail('other@example.test');
        $this->tokens->method('findByRawToken')->willReturn($this->tokenOwnedBy($other));
        $this->em->expects(self::never())->method('remove');

        $this->expectException(UnauthorizedHttpException::class);
        $this->expectExceptionMessage('auth.invalid_token');

        $this->controller->disconnect($this->request('Bearer abc123'));
    }

    public function testMyInfoWithoutUserReturnsUnauthorizedWithChallenge(): void
    {
        try {
            $this->controller->getMyInfo();
            self::fail('An exception was expected.');
        } catch (UnauthorizedHttpException $exception) {
            self::assertSame('auth.unauthorized', $exception->getMessage());
            self::assertSame('Bearer', $exception->getHeaders()['WWW-Authenticate']);
        }
    }
}
