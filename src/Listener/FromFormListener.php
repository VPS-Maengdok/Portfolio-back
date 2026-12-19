<?php

namespace App\Listener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[AsEventListener(event: KernelEvents::REQUEST, priority: 0)]
final class FromFormListener
{
    private const PUBLIC_ROUTES = ['link_search', 'health'];

    public function __construct(private readonly AuthorizationCheckerInterface $authorizationChecker) {}

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || !filter_var($request->query->get('fromForm'), FILTER_VALIDATE_BOOL)) {
            return;
        }

        if (in_array($request->attributes->get('_route'), self::PUBLIC_ROUTES, true)) {
            return;
        }

        if (!$this->authorizationChecker->isGranted('ROLE_ADMIN')) {
            throw new AccessDeniedException('error.forbidden');
        }
    }
}
