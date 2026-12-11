<?php

namespace App\Security;

use App\Service\Shared\ApiResponseService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

class ApiAuthenticationEntryPoint implements AuthenticationEntryPointInterface
{
    public function __construct(private readonly ApiResponseService $apiResponse) {}

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        $response = $this->apiResponse->getApiResponse(
            Response::HTTP_UNAUTHORIZED,
            ['result' => Response::$statusTexts[Response::HTTP_UNAUTHORIZED], 'msg' => 'error.unauthorized'],
        );
        $response->headers->set('WWW-Authenticate', 'Bearer');

        return $response;
    }
}
