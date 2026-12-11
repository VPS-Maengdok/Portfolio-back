<?php

namespace App\Listener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::REQUEST, priority: 100)]
final class LocaleListener
{
    public const SUPPORTED = ['fr', 'en', 'ko'];
    public const DEFAULT = 'fr';

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();

        $requested = strtolower((string) $request->query->get('locale', ''));

        if (!in_array($requested, self::SUPPORTED, true)) {
            $requested = $request->headers->has('Accept-Language')
                ? ($request->getPreferredLanguage(self::SUPPORTED) ?? self::DEFAULT)
                : self::DEFAULT;
        }

        $request->setLocale($requested);
    }
}
