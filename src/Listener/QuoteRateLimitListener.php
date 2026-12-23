<?php

namespace App\Listener;

use App\Service\Shared\ClientFingerprint;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;

#[AsEventListener(event: 'kernel.request', priority: 16)]
final class QuoteRateLimitListener
{
    public function __construct(
        private readonly ClientFingerprint $fingerprint,
        #[Autowire(service: 'limiter.quote_estimate')]
        private readonly RateLimiterFactory $estimateLimiter,
        #[Autowire(service: 'limiter.quote_request')]
        private readonly RateLimiterFactory $requestLimiter
    ) {}

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $factory = match ($event->getRequest()->attributes->get('_route')) {
            'quote_estimate' => $this->estimateLimiter,
            'quote_create' => $this->requestLimiter,
            default => null,
        };

        if ($factory === null) {
            return;
        }

        $limit = $factory->create($this->fingerprint->of($event->getRequest()))->consume();

        if (!$limit->isAccepted()) {
            $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());

            throw new TooManyRequestsHttpException($retryAfter, 'error.too_many_requests');
        }
    }
}
