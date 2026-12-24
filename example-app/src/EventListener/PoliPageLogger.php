<?php

declare(strict_types=1);

namespace App\EventListener;

use PoliPage\Symfony\Event\PoliPageErrorEvent;
use PoliPage\Symfony\Event\PoliPageRetryEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final class PoliPageLogger
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    #[AsEventListener]
    public function onRetry(PoliPageRetryEvent $event): void
    {
        $this->logger->warning('Poli Page retry', [
            'attempt' => $event->sdkEvent->attempt,
            'delayMs' => $event->sdkEvent->delayMs,
            'code' => $event->sdkEvent->reason->errorCode,
        ]);
    }

    #[AsEventListener]
    public function onError(PoliPageErrorEvent $event): void
    {
        $this->logger->error('Poli Page error', [
            'code' => $event->exception->errorCode,
            'requestId' => $event->exception->requestId,
            'message' => $event->exception->getMessage(),
        ]);
    }
}
