<?php

namespace App\Tests\Listener;

use App\Listener\ExceptionListener;
use App\Service\Shared\ApiResponseService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class ExceptionListenerTest extends TestCase
{
    private function dispatch(\Throwable $e, string $env, bool $debug, ?LoggerInterface $logger = null): array
    {
        $stack = new RequestStack();
        $request = Request::create('/x');
        $stack->push($request);

        $listener = new ExceptionListener(
            new ApiResponseService($stack, $env),
            $logger ?? $this->createStub(LoggerInterface::class),
            $debug,
        );
        $event = new ExceptionEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $e);
        $listener($event);

        return json_decode($event->getResponse()->getContent(), true);
    }

    public function testServerErrorMessageIsHiddenAndLogged(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $body = $this->dispatch(new \RuntimeException('SQLSTATE[23505] secret'), 'prod', false, $logger);

        self::assertSame(500, $body['request']['code']);
        self::assertSame(ExceptionListener::GENERIC_MESSAGE, $body['request']['msg']);
        self::assertStringNotContainsString('SQLSTATE', json_encode($body));
        self::assertArrayNotHasKey('file', $body['request']);
    }

    public function testClientErrorMessageIsKept(): void
    {
        $body = $this->dispatch(new NotFoundHttpException('Project not found.'), 'prod', false);

        self::assertSame(404, $body['request']['code']);
        self::assertSame('Project not found.', $body['request']['msg']);
    }

    public function testDebugExposesRealMessage(): void
    {
        $body = $this->dispatch(new \RuntimeException('boom'), 'dev', true);

        self::assertSame('boom', $body['request']['msg']);
        self::assertNotEmpty($body['request']['file']);
    }
}
