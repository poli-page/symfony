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

        $command = [
            \PHP_BINARY, self::ROOT.'/vendor/bin/phpunit',
            '--configuration', self::ROOT.'/example-app/phpunit.xml.dist',
            '--bootstrap', self::ROOT.'/tests/Fixtures/example-app-bootstrap.php',
            // Not in example-app/: removed with the run's other temporary files.
            '--cache-directory', self::$varDir.'/phpunit', '--fail-on-empty-test-suite',
        ];
        exec(implode(' ', array_map('escapeshellarg', $command)).' 2>&1', $output, $status);

        self::assertSame(0, $status, implode("\n", $output));
    }
}
