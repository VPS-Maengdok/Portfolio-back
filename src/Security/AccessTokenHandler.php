<?php

namespace App\Security;

use App\Repository\AccessTokenRepository;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

class AccessTokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(private readonly AccessTokenRepository $tokens) {}

    public function getUserBadgeFrom(string $accessToken): UserBadge
    {
        $token = $this->tokens->findValidToken($accessToken);

        if (!$token) {
            throw new AuthenticationException('auth.invalid_token');
        }

        return new UserBadge($token->getUser()->getUserIdentifier());
    }
}
