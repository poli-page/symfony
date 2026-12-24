<?php

declare(strict_types=1);

namespace App\Tests;

use App\EventListener\PoliPageLogger;
use PoliPage\Events\RetryEvent;
use PoliPage\PoliPageException;
use PoliPage\Symfony\Event\PoliPageErrorEvent;
use PoliPage\Symfony\Event\PoliPageRetryEvent;
use Psr\Log\AbstractLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class PoliPageLoggerTest extends KernelTestCase
{
    public function testTheAppLogsARetryAndAFailure(): void
    {
        self::bootKernel();
        $log = new class extends AbstractLogger {
            /** @var list<array{mixed, string, array<mixed>}> */
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [$level, (string) $message, $context];
            }
        };
        // The listener is created on its first event: until then it can be replaced.
        self::getContainer()->set(PoliPageLogger::class, new PoliPageLogger($log));
        $events = self::getContainer()->get('event_dispatcher');
        $error = new PoliPageException('Slow down.', 'RATE_LIMIT_EXCEEDED', 429, 'req_429');

        $events->dispatch(new PoliPageRetryEvent(new RetryEvent(1, 500.0, $error)));
        $events->dispatch(new PoliPageErrorEvent($error));

        self::assertSame([
            ['warning', 'Poli Page retry', ['attempt' => 1, 'delayMs' => 500.0, 'code' => 'RATE_LIMIT_EXCEEDED']],
            ['error', 'Poli Page error', ['code' => 'RATE_LIMIT_EXCEEDED', 'requestId' => 'req_429', 'message' => 'Slow down.']],
        ], $log->records);
    }
}
