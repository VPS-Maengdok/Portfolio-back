<?php

namespace App\Security;

use App\Service\Shared\ApiResponseService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;

class LoginFailureHandler implements AuthenticationFailureHandlerInterface
{
    public function __construct(private readonly ApiResponseService $apiResponse) {}

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): JsonResponse
    {
        if ($exception instanceof TooManyLoginAttemptsAuthenticationException) {
            return $this->apiResponse->getApiResponse(
                Response::HTTP_TOO_MANY_REQUESTS,
                ['result' => 'Too Many Requests', 'msg' => 'auth.too_many_attempts'],
            );
        }

        return $this->apiResponse->getApiResponse(
            Response::HTTP_UNAUTHORIZED,
            ['result' => 'Unauthorized', 'msg' => 'auth.invalid_credentials'],
        );
    }
}
