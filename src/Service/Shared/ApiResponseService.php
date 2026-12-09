<?php

namespace App\Service\Shared;

use DateTime;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;

class ApiResponseService
{
    public array $defaultStatus = ['result' => 'success', 'msg' => ''];

    public function __construct(
        private readonly RequestStack $request,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment = 'prod',
    ) {}

    public function getApiResponse(int $code, ?array $status = [], ?array $data = []): JsonResponse
    {
        if (count($status) === 0) {
            $status = $this->defaultStatus;
        }

        $response['request'] = [
            'result' => $status['result'],
            'code' => $code,
            'msg' => $status['msg'],
        ];

        if (in_array($this->environment, ['dev', 'test'], true)) {
            $currentRequest = $this->request->getCurrentRequest();

            $response['request'] += [
                'datetime' => (new DateTime())->format('Y-m-d H:i:s'),
                'uri' => $currentRequest?->getRequestUri() ?? '',
                'method' => $currentRequest?->getMethod() ?? '',
                'from' => $currentRequest?->getHost() ?? '',
                'file' => $status['file'] ?? '',
                'line' => $status['line'] ?? '',
            ];
        }

        $response['data'] = $data;

        return new JsonResponse($response);
    }
}
