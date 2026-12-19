<?php

namespace App\Tests\Listener;

use App\Listener\FromFormListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class FromFormListenerTest extends TestCase
{
    private function dispatch(string $uri, ?string $route, bool $isAdmin, int $type = HttpKernelInterface::MAIN_REQUEST): void
    {
        $request = Request::create($uri);
        if ($route !== null) {
            $request->attributes->set('_route', $route);
        }

        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn($isAdmin);

        (new FromFormListener($checker))(new RequestEvent($this->createStub(HttpKernelInterface::class), $request, $type));
    }

    public static function allowedRequests(): iterable
    {
        yield 'admin with fromForm' => ['/project/1?fromForm=true', 'project_details', true];
        yield 'anonymous without fromForm' => ['/project/1', 'project_details', false];
        yield 'anonymous with fromForm false' => ['/project/1?fromForm=false', 'project_details', false];
        yield 'anonymous on the public link search' => ['/link/search?label=x&fromForm=true', 'link_search', false];
        yield 'anonymous on the health route' => ['/health?fromForm=true', 'health', false];
    }

    #[DataProvider('allowedRequests')]
    public function testAllowedRequestsPass(string $uri, string $route, bool $isAdmin): void
    {
        $this->dispatch($uri, $route, $isAdmin);

        $this->addToAssertionCount(1);
    }

    public function testNonAdminWithFromFormIsDenied(): void
    {
        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('error.forbidden');

        $this->dispatch('/project/1?fromForm=true', 'project_details', false);
    }

    public function testSubRequestsAreIgnored(): void
    {
        $this->dispatch('/project/1?fromForm=true', 'project_details', false, HttpKernelInterface::SUB_REQUEST);

        $this->addToAssertionCount(1);
    }
}
