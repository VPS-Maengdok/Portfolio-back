<?php

namespace App\Service\Shared;

use DateTime;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;

class ApiResponseService
{
    private const KEY_PATTERN = '/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/';
    private const KEYS_WITHOUT_NAMESPACE = ['internal_error'];

    public array $defaultStatus = ['result' => 'success', 'msg' => ''];

    public function __construct(
        private readonly RequestStack $request,
        private readonly TranslatorInterface $translator,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment = 'prod',
    ) {}

    public static function isKey(string $value): bool
    {
        return in_array($value, self::KEYS_WITHOUT_NAMESPACE, true) || preg_match(self::KEY_PATTERN, $value) === 1;
    }

    public function getApiResponse(int $code, ?array $status = [], ?array $data = []): JsonResponse
    {
        if (count($status) === 0) {
            $status = $this->defaultStatus;
        }

        $currentRequest = $this->request->getCurrentRequest();
        $message = (string) $status['msg'];

        $response['request'] = [
            'result' => $status['result'],
            'code' => $code,
            'msg' => $message,
        ];

        if (self::isKey($message)) {
            $response['request']['key'] = $message;
            $response['request']['msg'] = $this->translator->trans($message, [], 'messages', $currentRequest?->getLocale());
        }

        if (in_array($this->environment, ['dev', 'test'], true)) {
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

        return new JsonResponse($response, $code);
    }
}
