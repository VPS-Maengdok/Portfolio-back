<?php

namespace App\Security;

use App\Service\Shared\ApiResponseService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;

class AccessTokenFailureHandler implements AuthenticationFailureHandlerInterface
{
    public function __construct(private readonly ApiResponseService $apiResponse) {}

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): JsonResponse
    {
        $response = $this->apiResponse->getApiResponse(
            Response::HTTP_UNAUTHORIZED,
            ['result' => Response::$statusTexts[Response::HTTP_UNAUTHORIZED], 'msg' => 'auth.invalid_token'],
        );
        $response->headers->set('WWW-Authenticate', 'Bearer');

        return $response;
    }
}
