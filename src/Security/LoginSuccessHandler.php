<?php

namespace App\Security;

use App\Entity\AccessToken;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;

class LoginSuccessHandler implements AuthenticationSuccessHandlerInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        #[Autowire('%app.access_token_ttl%')]
        private string $tokenTtl,
    ) {}

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): JsonResponse
    {
        $user = $token->getUser();
        $rawToken = bin2hex(random_bytes(32));

        $accessToken = new AccessToken();
        $accessToken->setTokenHash(AccessToken::hash($rawToken));
        $accessToken->setUser($user);
        $accessToken->setExpiresAt((new DateTimeImmutable())->add(new DateInterval($this->tokenTtl)));

        $this->em->persist($accessToken);
        $this->em->flush();

        return new JsonResponse([
            'token' => $rawToken,
            'expiresAt' => $accessToken->getExpiresAt()->format(DATE_ATOM),
        ]);
    }
}
