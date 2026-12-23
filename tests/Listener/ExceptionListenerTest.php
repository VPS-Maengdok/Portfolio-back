<?php

namespace App\Tests\Listener;

use App\Listener\ExceptionListener;
use App\Service\Shared\ApiResponseService;
use Doctrine\DBAL\Driver\Exception as DriverExceptionInterface;
use Doctrine\DBAL\Exception\NotNullConstraintViolationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final class ExceptionListenerTest extends TestCase
{
    private function dispatch(\Throwable $exception, string $environment = 'prod', bool $debug = false, ?LoggerInterface $logger = null): Response
    {
        $stack = new RequestStack();
        $request = Request::create('/x');
        $stack->push($request);

        $listener = new ExceptionListener(
            new ApiResponseService($stack, new Translator('fr'), $environment),
            $logger ?? $this->createStub(LoggerInterface::class),
            $debug,
        );
        $event = new ExceptionEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $exception);
        $listener($event);

        return $event->getResponse();
    }

    private function body(Response $response): array
    {
        return json_decode($response->getContent(), true);
    }

    public static function statuses(): iterable
    {
        yield '401' => [new AuthenticationException('x'), 401, 'error.unauthorized'];
        yield '403' => [new AccessDeniedException('x'), 403, 'error.forbidden'];
        yield '404' => [new NotFoundHttpException('Project not found.'), 404, 'error.not_found'];
        yield '405' => [new MethodNotAllowedHttpException(['GET']), 405, 'error.method_not_allowed'];
        yield '409' => [new ConflictHttpException('picture.duplicate'), 409, 'picture.duplicate'];
        yield '422' => [new UnprocessableEntityHttpException('upload.invalid_size'), 422, 'upload.invalid_size'];
        yield '500' => [new \RuntimeException('SQLSTATE[23505] secret'), 500, 'error.internal'];
    }

    #[DataProvider('statuses')]
    public function testRealHttpStatusAndStableKey(\Throwable $exception, int $status, string $key): void
    {
        $response = $this->dispatch($exception);
        $body = $this->body($response);

        self::assertSame($status, $response->getStatusCode());
        self::assertSame($status, $body['request']['code']);
        self::assertSame($key, $body['request']['key']);
        self::assertSame($key, $body['request']['msg']);
        self::assertStringNotContainsString('SQLSTATE', $response->getContent());
        self::assertArrayNotHasKey('file', $body['request']);
    }

    public function testServerErrorIsLogged(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $this->dispatch(new \RuntimeException('boom'), 'prod', false, $logger);
    }

    private function recordingLogger(): object
    {
        return new class extends AbstractLogger {
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
            }
        };
    }

    public function testServerErrorLogNeverContainsTheExceptionMessage(): void
    {
        $logger = $this->recordingLogger();

        $this->dispatch(new \RuntimeException('Failed for jean@example.test'), 'prod', false, $logger);

        self::assertCount(1, $logger->records);
        self::assertStringNotContainsString('jean@example.test', json_encode($logger->records, JSON_THROW_ON_ERROR));
        self::assertSame(\RuntimeException::class, $logger->records[0]['context']['class']);
    }

    public function testDatabaseConstraintDetailIsKeptOutOfTheLog(): void
    {
        $driver = new class('DETAIL: Failing row contains (1, Jean, jean@example.test, secret message).') extends \Exception implements DriverExceptionInterface {
            public function getSQLState(): ?string
            {
                return '23502';
            }
        };
        $logger = $this->recordingLogger();

        $this->dispatch(new \RuntimeException('wrapped', 0, new NotNullConstraintViolationException($driver, null)), 'prod', false, $logger);

        $encoded = json_encode($logger->records, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('jean@example.test', $encoded);
        self::assertStringNotContainsString('secret message', $encoded);
        self::assertSame('23502', $logger->records[0]['context']['sqlState']);
        self::assertContains(NotNullConstraintViolationException::class, $logger->records[0]['context']['chain']);
    }

    public function testClientErrorIsNotLoggedAsError(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');

        $this->dispatch(new NotFoundHttpException(), 'prod', false, $logger);
    }

    public function testDebugExposesRealMessageAndLocation(): void
    {
        $body = $this->body($this->dispatch(new \RuntimeException('boom'), 'dev', true));

        self::assertSame('boom', $body['request']['msg']);
        self::assertNotEmpty($body['request']['file']);
    }

    public function testValidationViolationsAreExposed(): void
    {
        $violations = new ConstraintViolationList([
            new ConstraintViolation('Not blank', null, [], null, 'slug', null),
        ]);
        $exception = new UnprocessableEntityHttpException('Validation failed.', new ValidationFailedException(null, $violations));

        $response = $this->dispatch($exception);
        $body = $this->body($response);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('error.validation_failed', $body['request']['key']);
        self::assertSame([['path' => 'slug', 'msg' => 'Not blank']], $body['data']['violations']);
    }
}
