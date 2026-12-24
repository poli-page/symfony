<?php

declare(strict_types=1);

namespace PoliPage\Symfony\Tests\Contract;

use PHPUnit\Framework\TestCase;

/**
 * The example app's own tests (example-app/tests/), which the docs' Testing page
 * embeds. They run in their own process, as `vendor/bin/phpunit` does in
 * example-app/, but with the bundle's vendor/.
 */
final class ExampleAppSuiteTest extends TestCase
{
    use BootsExampleApp;

    private const ROOT = __DIR__.'/../..';

    public function testTheExampleAppsOwnTestsPass(): void
    {
        foreach (self::varDirs() as $name => $dir) {
            $this->setEnv($name, $dir);
        }

        $process = proc_open([
            \PHP_BINARY, self::ROOT.'/vendor/bin/phpunit',
            '--configuration', self::ROOT.'/example-app/phpunit.xml.dist',
            '--bootstrap', self::ROOT.'/tests/Fixtures/example-app-bootstrap.php',
            '--do-not-cache-result', '--fail-on-empty-test-suite',
        ], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        self::assertSame(0, proc_close($process), $output);
    }
}
