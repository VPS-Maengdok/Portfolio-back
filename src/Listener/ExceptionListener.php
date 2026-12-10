<?php

namespace App\Listener;

use App\Service\Shared\ApiResponseService;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

class ExceptionListener
{
    public const GENERIC_MESSAGE = 'internal_error';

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
            $this->logger->error('Unhandled exception: {message}', [
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);
        }

        $exposeMessage = $isClientError || $this->debug;

        $status = [
            'result' => Response::$statusTexts[$code] ?? 'Error',
            'msg' => $exposeMessage ? $exception->getMessage() : self::GENERIC_MESSAGE,
        ];

        if ($this->debug) {
            $status['file'] = $exception->getFile();
            $status['line'] = $exception->getLine();
        }

        $response = $this->apiResponse->getApiResponse($code, $status);

        if ($exception instanceof HttpExceptionInterface) {
            foreach ($exception->getHeaders() as $message => $value) {
                $response->headers->set($message, $value);
            }
        }

        $event->setResponse($response);
    }
}
