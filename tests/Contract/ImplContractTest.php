<?php

declare(strict_types=1);

namespace PoliPage\Symfony\Tests\Contract;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\SkippedTest;
use PHPUnit\Framework\TestCase;
use PoliPage\Symfony\Tests\RestoresGlobalHandlers;
use RuntimeException;
use stdClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Throwable;

/**
 * Runs the `impl` cases of the API contract (poli-page/api-contract, file at
 * env POLI_CONTRACT) against the example app in example-app/: its Kernel,
 * config/ and controllers. Per case, a local mock API answers the case's
 * `responses`, the app's SDK points at it through its POLI_PAGE_BASE_URL
 * (the app's `poli_page.base_url`), the request goes through the
 * framework's KernelBrowser, and the app's answer and the SDK's requests are
 * compared with `expect`. The SDK keeps its default retry settings.
 *
 * Every impl case must pass: `testEveryCasePassed` compares the ids that passed
 * with the contract's. Without POLI_CONTRACT the tests fail.
 *
 * The contract repo's `check-consumer.py`, downloaded at the commit
 * api-contract.pin names, checks that the calls of the app's demo manifest are
 * the contract's `implDemo`, plus renderToFile and the error one, both ways
 * (`manifest`), and that the README and the docs site name every `implDemo`
 * route and the CHANGELOG announces a moved pin (`docs`). It needs python3 and
 * network access.
 */
final class ImplContractTest extends TestCase
{
    use BootsExampleApp;
    use RestoresGlobalHandlers;

    private const FORMAT_VERSION = 6;

    private const ROOT = __DIR__.'/../..';

    private const MANIFEST = self::ROOT.'/example-app/public/demo-manifest.json';

    private const API_KEY = 'pp_sandbox_0123456789abcdef0123456789abcdef';

    private const UUID_V4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    private const REQUEST_FIELDS = ['method', 'path'];

    private const EXPECT_FIELDS = ['status', 'location', 'contentType', 'json', 'text', 'base64', 'requests'];

    private const EXPECTED_REQUEST_FIELDS = ['method', 'path', 'auth', 'idempotencyKey', 'json'];

    /** @var array<string, array{assoc: array<string, mixed>, responses: list<mixed>}>|null */
    private static ?array $contract = null;

    private static ?string $checkScript = null;

    /** @var list<string> the ids of the cases that passed */
    private static array $passed = [];

    /**
     * @return iterable<string, array{string}>
     */
    public static function implCases(): iterable
    {
        try {
            $ids = array_keys(self::contract());
        } catch (Throwable) {
            // The test reports why: a missing POLI_CONTRACT, or an invalid contract.
            yield 'contract.json' => [''];

            return;
        }
        foreach ($ids as $id) {
            yield $id => [$id];
        }
    }

    #[DataProvider('implCases')]
    public function testImplCase(string $id): void
    {
        $case = self::contract()[$id] ?? throw new RuntimeException('No impl case '.$id);
        $this->runCase($case['assoc'], $case['responses']);
        self::$passed[] = $id;
    }

    /**
     * Declared after testImplCase, which PHPUnit runs first: a case that failed,
     * was skipped or was never yielded fails here.
     */
    public function testEveryCasePassed(): void
    {
        self::assertEveryCasePassed(array_keys(self::contract()), self::$passed);
    }

    public function testACaseThatDidNotPassFailsThePassedIdCheck(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('passed case ids');

        self::assertEveryCasePassed(['a', 'b'], ['a']);
    }

    public function testAMissingContractFails(): void
    {
        $this->setEnv('POLI_CONTRACT', '');
        self::$contract = null;
        try {
            $this->testImplCase('contract.json');
            $thrown = null;
        } catch (Throwable $e) {
            $thrown = $e;
        }

        self::assertNotNull($thrown);
        // A skip is a Throwable too, and would leave the run green.
        self::assertNotInstanceOf(SkippedTest::class, $thrown);
        self::assertStringContainsString('POLI_CONTRACT is not set', $thrown->getMessage());
    }

    public function testTheDemoManifestHoldsExactlyTheContractsDemoRoutes(): void
    {
        self::assertSame([0, ''], self::checkConsumer('manifest', self::MANIFEST));
    }

    public function testTheDocsCoverEveryDemoRoute(): void
    {
        self::fetchHistory();

        self::assertSame([0, ''], self::checkConsumer('docs'));
    }

    public function testTheSdkPinAndTheContractPinNameTheSameContract(): void
    {
        self::assertSame([0, ''], self::checkConsumer('pins', '--sdk', 'poli-page/sdk-php'));
    }

    public function testAnExtraDemoRouteFailsTheManifestCheck(): void
    {
        $manifest = self::object(json_decode((string) file_get_contents(self::MANIFEST), true, 512, \JSON_THROW_ON_ERROR), 'manifest');
        $manifest['calls'] = [...self::list($manifest['calls'] ?? null, 'calls'), ['call' => 'documents->list()', 'method' => 'GET', 'route' => '/documents']];
        $extended = (string) tempnam(sys_get_temp_dir(), 'poli-manifest-');
        file_put_contents($extended, json_encode($manifest, \JSON_THROW_ON_ERROR));
        try {
            $result = self::checkConsumer('manifest', $extended);
        } finally {
            unlink($extended);
        }

        self::assertSame([1, $extended.": not in the contract: documents->list() GET /documents\n"], $result);
    }

    public function testAFailedScriptDownloadIsRetried(): void
    {
        $mock = new MockServer([(object) ['status' => 503], (object) ['status' => 200, 'text' => 'the script']]);
        try {
            $script = self::download($mock->origin.'/check-consumer.py');
        } finally {
            $recording = $mock->stop();
        }

        self::assertSame('the script', $script);
        self::assertCount(2, $recording['requests']);
    }

    public function testAScriptDownloadThatKeepsFailingSaysWhy(): void
    {
        $mock = new MockServer(array_fill(0, 3, (object) ['status' => 404]));
        try {
            self::download($mock->origin.'/check-consumer.py', 3);
            $message = '';
        } catch (RuntimeException $e) {
            $message = $e->getMessage();
        } finally {
            $recording = $mock->stop();
        }

        self::assertStringContainsString('404', $message);
        self::assertCount(3, $recording['requests']);
    }

    /**
     * The docs check reads the last release from the tags and the history, and
     * CI's checkout holds one commit and no tag.
     */
    private static function fetchHistory(): void
    {
        $git = 'git -C '.escapeshellarg(self::ROOT);
        if ('true' !== exec($git.' rev-parse --is-shallow-repository')) {
            return;
        }
        // --force: on a tag push, the checkout's own copy of the tag differs from the remote's.
        exec($git.' fetch --quiet --unshallow --tags --force origin "$('.$git.' rev-parse HEAD)" 2>&1', $output, $status);
        self::assertSame(0, $status, implode("\n", $output));
    }

    /**
     * @return array{int, string} the exit code of `check-consumer.py`, run from the repo root, and what it printed
     */
    private static function checkConsumer(string ...$arguments): array
    {
        $commit = strtok((string) file_get_contents(self::ROOT.'/api-contract.pin'), ' ');
        $url = 'https://raw.githubusercontent.com/poli-page/api-contract/'.$commit.'/check-consumer.py';
        $script = self::$checkScript ??= self::download($url);
        $process = proc_open(['python3', '-', ...array_values($arguments)], [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $pipes, self::ROOT);
        if (!is_resource($process) || !is_resource($pipes[0] ?? null) || !is_resource($pipes[1] ?? null)) {
            throw new RuntimeException('Cannot start python3');
        }
        fwrite($pipes[0], $script);
        fclose($pipes[0]);
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        return [proc_close($process), $output];
    }

    private static function download(string $url, int $attempts = 12): string
    {
        for ($attempt = 1;; ++$attempt) {
            error_clear_last();
            $content = @file_get_contents($url);
            if (false !== $content) {
                return $content;
            }
            if ($attempts === $attempt) {
                throw new RuntimeException('Cannot download '.$url.': '.(error_get_last()['message'] ?? 'unknown error'));
            }
            sleep($attempt);
        }
    }

    /**
     * @param list<string> $ids    the contract's impl case ids
     * @param list<string> $passed the ids of the cases that passed
     */
    private static function assertEveryCasePassed(array $ids, array $passed): void
    {
        sort($ids);
        sort($passed);
        self::assertSame($ids, $passed, 'passed case ids');
    }

    /**
     * @param array<string, mixed> $case
     * @param list<mixed>          $responses
     */
    private function runCase(array $case, array $responses): void
    {
        $mock = new MockServer($responses);
        try {
            $this->setEnv('POLI_PAGE_API_KEY', self::API_KEY);
            $this->setEnv('POLI_PAGE_BASE_URL', $mock->origin);
            $kernel = self::bootExampleApp();
            try {
                // The contract's error cases go through the bundle's exception listener.
                self::assertTrue($kernel->getContainer()->has('poli_page.exception_listener'), 'The example app turns off the exception listener (poli_page.exception_listener.enabled); the contract needs it on');
                $request = self::object(self::substitute($case['request'] ?? null, $mock->origin), 'request');
                self::onlyFields($request, self::REQUEST_FIELDS, 'request');
                $client = new KernelBrowser($kernel);
                $client->request(self::string($request['method'] ?? null, 'request.method'), self::string($request['path'] ?? null, 'request.path'));
                $response = $client->getResponse();
                // The browser's copy: it has already sent a streamed response, which cannot be sent twice.
                $body = $client->getInternalResponse()->getContent();
            } finally {
                $kernel->shutdown();
            }
        } finally {
            $recording = $mock->stop();
        }

        self::assertSame([], $recording['problems'], 'The mock server could not answer as the case says');
        $expect = self::object(self::substitute($case['expect'] ?? null, $mock->origin), 'expect');
        self::onlyFields($expect, self::EXPECT_FIELDS, 'expect');
        $context = \sprintf("\nAnswer: %d %s\n%s", $response->getStatusCode(), (string) $response->headers->get('Content-Type'), substr($body, 0, 2000));

        self::assertSame($expect['status'] ?? null, $response->getStatusCode(), 'status'.$context);
        if (\array_key_exists('location', $expect)) {
            self::assertSame($expect['location'], $response->headers->get('Location'), 'location'.$context);
        }
        if (\array_key_exists('contentType', $expect)) {
            $mediaType = strtolower(trim(explode(';', (string) $response->headers->get('Content-Type'))[0]));
            self::assertSame($expect['contentType'], $mediaType, 'contentType'.$context);
        }
        if (\array_key_exists('json', $expect)) {
            $json = json_decode($body, true);
            self::assertSame(\JSON_ERROR_NONE, json_last_error(), 'json: the body is not JSON'.$context);
            self::assertSame(self::sortKeys($expect['json']), self::sortKeys($json), 'json'.$context);
        }
        if (\array_key_exists('text', $expect)) {
            self::assertSame($expect['text'], $body, 'text'.$context);
        }
        if (\array_key_exists('base64', $expect)) {
            self::assertSame($expect['base64'], base64_encode($body), 'base64'.$context);
        }
        if (\array_key_exists('requests', $expect)) {
            self::assertRequests(self::list($expect['requests'], 'expect.requests'), $recording['requests']);
        }
    }

    /**
     * @param list<mixed>                                                                                                $expected
     * @param list<array{method: string, target: string, authorization: ?string, idempotencyKey: ?string, body: string}> $actual
     */
    private static function assertRequests(array $expected, array $actual): void
    {
        $seen = array_map(static fn (array $r): string => $r['method'].' '.$r['target'], $actual);
        self::assertCount(\count($expected), $actual, 'requests the SDK sent: '.implode(', ', $seen));

        /** @var array<string, string> $stableKeys method and path => the key of the call's first attempt */
        $stableKeys = [];
        foreach ($expected as $index => $item) {
            $want = self::object($item, 'expect.requests['.$index.']');
            self::onlyFields($want, self::EXPECTED_REQUEST_FIELDS, 'expect.requests['.$index.']');
            $got = $actual[$index];
            $label = \sprintf('request %d (%s %s)', $index + 1, $got['method'], $got['target']);

            self::assertSame($want['method'] ?? null, $got['method'], $label.': method');
            self::assertSame($want['path'] ?? null, $got['target'], $label.': path');

            match ($want['auth'] ?? null) {
                'bearer' => self::assertSame('Bearer '.self::API_KEY, $got['authorization'], $label.': Authorization'),
                'none' => self::assertNull($got['authorization'], $label.': no Authorization header'),
                default => self::fail($label.': unknown auth '.json_encode($want['auth'] ?? null)),
            };

            if (\array_key_exists('json', $want)) {
                $sent = json_decode($got['body'], true);
                self::assertSame(\JSON_ERROR_NONE, json_last_error(), $label.': the body is not JSON');
                self::assertSame(self::sortKeys($want['json']), self::sortKeys($sent), $label.': JSON body');
            }

            $key = $got['idempotencyKey'];
            switch ($want['idempotencyKey'] ?? null) {
                case 'stable':
                    self::assertIsString($key, $label.': Idempotency-Key is missing');
                    self::assertMatchesRegularExpression(self::UUID_V4, $key, $label.': Idempotency-Key is not a lowercase UUID v4');
                    $call = $got['method'].' '.$got['target'];
                    $stableKeys[$call] ??= $key;
                    self::assertSame($stableKeys[$call], $key, $label.': Idempotency-Key changed between attempts');
                    break;
                case 'absent':
                    self::assertNull($key, $label.': Idempotency-Key must be absent');
                    break;
                default:
                    self::fail($label.': unknown idempotencyKey '.json_encode($want['idempotencyKey'] ?? null));
            }
        }
    }

    /**
     * @return array<string, array{assoc: array<string, mixed>, responses: list<mixed>}>
     */
    private static function contract(): array
    {
        return self::$contract ??= self::readContract();
    }

    /**
     * @return array<string, array{assoc: array<string, mixed>, responses: list<mixed>}>
     */
    private static function readContract(): array
    {
        $path = getenv('POLI_CONTRACT');
        if (false === $path || '' === $path) {
            throw new RuntimeException('POLI_CONTRACT is not set: point it at the contract.json of poli-page/api-contract');
        }
        $text = @file_get_contents($path);
        if (false === $text) {
            throw new RuntimeException(\sprintf('POLI_CONTRACT=%s cannot be read', $path));
        }
        $assoc = json_decode($text, true, 512, \JSON_THROW_ON_ERROR);
        // Decoded again with objects, so the mock answers a JSON `{}` as `{}`.
        $objects = json_decode($text, false, 512, \JSON_THROW_ON_ERROR);
        if (!\is_array($assoc) || !$objects instanceof stdClass) {
            throw new RuntimeException('contract.json is not an object');
        }
        if (self::FORMAT_VERSION !== ($assoc['formatVersion'] ?? null)) {
            throw new RuntimeException(\sprintf('contract.json formatVersion %s is not supported (this test reads format %d)', json_encode($assoc['formatVersion'] ?? null), self::FORMAT_VERSION));
        }
        $cases = self::list($assoc['cases'] ?? null, 'cases');
        $caseObjects = self::list($objects->cases ?? null, 'cases');

        $impl = [];
        foreach ($cases as $index => $raw) {
            $case = self::object($raw, \sprintf('cases[%d]', $index));
            $kind = $case['kind'] ?? null;
            if ('sdk' === $kind) {
                continue;
            }
            if ('impl' !== $kind) {
                throw new RuntimeException(\sprintf('cases[%d] has kind %s: only "sdk" and "impl" are known', $index, json_encode($kind)));
            }
            $id = self::string($case['id'] ?? null, \sprintf('cases[%d].id', $index));
            if (isset($impl[$id])) {
                throw new RuntimeException('Duplicate case id '.$id);
            }
            $object = $caseObjects[$index] ?? null;
            $responses = $object instanceof stdClass ? ($object->responses ?? null) : null;
            $impl[$id] = ['assoc' => $case, 'responses' => self::list($responses, $id.'.responses')];
        }
        if ([] === $impl) {
            throw new RuntimeException('contract.json has no "impl" case');
        }

        return $impl;
    }

    private static function substitute(mixed $value, string $origin): mixed
    {
        if (\is_string($value)) {
            return (string) preg_replace_callback('/\{\{([^}]*)\}\}/', static function (array $match) use ($origin): string {
                if ('mock' === $match[1]) {
                    return $origin;
                }
                if (1 === preg_match('/^httpDate\+(\d+)$/', $match[1], $date)) {
                    return gmdate('D, d M Y H:i:s', (int) round(microtime(true) + (int) $date[1])).' GMT';
                }
                throw new RuntimeException(\sprintf('Unknown contract placeholder {{%s}}', $match[1]));
            }, $value);
        }
        if (\is_array($value)) {
            return array_map(static fn (mixed $item): mixed => self::substitute($item, $origin), $value);
        }

        return $value;
    }

    private static function sortKeys(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }
        $sorted = array_map(self::sortKeys(...), $value);
        if (!array_is_list($sorted)) {
            ksort($sorted);
        }

        return $sorted;
    }

    /**
     * @param array<string, mixed> $value
     * @param list<string>         $known
     */
    private static function onlyFields(array $value, array $known, string $what): void
    {
        $unknown = array_diff(array_keys($value), $known);
        if ([] !== $unknown) {
            throw new RuntimeException(\sprintf('%s has fields this test does not check: %s', $what, implode(', ', $unknown)));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function object(mixed $value, string $what): array
    {
        if (!\is_array($value) || ([] !== $value && array_is_list($value))) {
            throw new RuntimeException($what.' is not an object');
        }
        $out = [];
        foreach ($value as $key => $item) {
            $out[(string) $key] = $item;
        }

        return $out;
    }

    /**
     * @return list<mixed>
     */
    private static function list(mixed $value, string $what): array
    {
        if (!\is_array($value) || !array_is_list($value)) {
            throw new RuntimeException($what.' is not a list');
        }

        return $value;
    }

    private static function string(mixed $value, string $what): string
    {
        return \is_string($value) ? $value : throw new RuntimeException($what.' is not a string');
    }
}
