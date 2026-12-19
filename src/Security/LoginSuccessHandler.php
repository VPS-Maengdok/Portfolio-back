<?php

namespace App\Security;

use App\Entity\AccessToken;
use App\Service\Shared\ApiResponseService;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;

class LoginSuccessHandler implements AuthenticationSuccessHandlerInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ApiResponseService $apiResponse,
        #[Autowire('%app.access_token_ttl%')]
        private readonly string $tokenTtl,
    ) {}

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): JsonResponse
    {
        $rawToken = bin2hex(random_bytes(32));

        $accessToken = (new AccessToken())
            ->setTokenHash(AccessToken::hash($rawToken))
            ->setUser($token->getUser())
            ->setExpiresAt((new DateTimeImmutable())->add(new DateInterval($this->tokenTtl)));

        $this->em->persist($accessToken);
        $this->em->flush();

        $response = $this->apiResponse->getApiResponse(
            Response::HTTP_OK,
            ['result' => 'success', 'msg' => 'auth.logged_in'],
            [
                'token' => $rawToken,
                'expiresAt' => $accessToken->getExpiresAt()->format(DATE_ATOM),
            ],
        );

        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
