<?php

namespace App\Listener;

use App\Service\Shared\ApiResponseService;
use Doctrine\DBAL\Exception\DriverException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Validator\Exception\ValidationFailedException;

class ExceptionListener
{
    public const GENERIC_MESSAGE = 'error.internal';

    private const STATUS_KEYS = [
        Response::HTTP_BAD_REQUEST => 'error.bad_request',
        Response::HTTP_UNAUTHORIZED => 'error.unauthorized',
        Response::HTTP_FORBIDDEN => 'error.forbidden',
        Response::HTTP_NOT_FOUND => 'error.not_found',
        Response::HTTP_METHOD_NOT_ALLOWED => 'error.method_not_allowed',
        Response::HTTP_CONFLICT => 'error.conflict',
        Response::HTTP_UNPROCESSABLE_ENTITY => 'error.validation_failed',
        Response::HTTP_TOO_MANY_REQUESTS => 'error.too_many_requests',
    ];

    public function __construct(
        private ApiResponseService $apiResponse,
        private LoggerInterface $logger,
        #[Autowire('%kernel.debug%')]
        private bool $debug = false,
    ) {}

    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        $code = match (true) {
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            $exception instanceof AuthenticationException => Response::HTTP_UNAUTHORIZED,
            $exception instanceof AccessDeniedException => Response::HTTP_FORBIDDEN,
            default => Response::HTTP_INTERNAL_SERVER_ERROR,
        };

        $isClientError = $code >= 400 && $code < 500;

        if (!$isClientError) {
            $this->logger->error('Unhandled exception of class {class}', $this->logContext($exception));
        }

        $status = [
            'result' => Response::$statusTexts[$code] ?? 'Error',
            'msg' => $this->resolveMessage($exception, $code, $isClientError),
        ];

        if ($this->debug) {
            $status['file'] = $exception->getFile();
            $status['line'] = $exception->getLine();
        }

        $response = $this->apiResponse->getApiResponse($code, $status, $this->resolveData($exception));

        if ($exception instanceof HttpExceptionInterface) {
            foreach ($exception->getHeaders() as $name => $value) {
                $response->headers->set($name, $value);
            }
        }

        $event->setResponse($response);
    }

    private function logContext(\Throwable $exception): array
    {
        $chain = [];
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            $chain[] = $current::class;
        }

        $context = [
            'class' => $exception::class,
            'chain' => $chain,
            'code' => $exception->getCode(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ];

        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof DriverException) {
                $context['sqlState'] = $current->getSQLState();
                break;
            }
        }

        return $context;
    }

    private function resolveMessage(\Throwable $exception, int $code, bool $isClientError): string
    {
        if (!$isClientError) {
            return $this->debug ? $exception->getMessage() : self::GENERIC_MESSAGE;
        }

        $message = $exception->getMessage();

        if ($exception instanceof HttpExceptionInterface && ApiResponseService::isKey($message)) {
            return $message;
        }

        return self::STATUS_KEYS[$code] ?? 'error.bad_request';
    }

    private function resolveData(\Throwable $exception): array
    {
        $previous = $exception->getPrevious();

        if (!$previous instanceof ValidationFailedException) {
            return [];
        }

        $violations = [];
        foreach ($previous->getViolations() as $violation) {
            $entry = [
                'path' => $violation->getPropertyPath(),
                'msg' => (string) $violation->getMessage(),
            ];

            if (ApiResponseService::isKey($violation->getMessageTemplate())) {
                $entry['key'] = $violation->getMessageTemplate();
            }

            $violations[] = $entry;
        }

        return ['violations' => $violations];
    }
}
