<?php

declare(strict_types=1);

namespace PoliPage\Symfony\Tests\Contract;

use App\Kernel;
use Closure;
use Composer\InstalledVersions;
use FilesystemIterator;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoliPage\Internal\Version;
use PoliPage\Symfony\Tests\RestoresGlobalHandlers;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The demo routes of the example app take their input from the query: the
 * render routes read `project`, `template` and `name`, the thumbnails route
 * reads `width` and `format`. Each case runs the app through the framework's
 * KernelBrowser against a local mock API (see ImplContractTest) and reads the
 * body the SDK sent to it.
 */
final class ExampleAppDemoTest extends TestCase
{
    use BootsExampleApp;
    use RestoresGlobalHandlers;

    private const APP = __DIR__.'/../../example-app';

    private const API_KEY = 'pp_sandbox_0123456789abcdef0123456789abcdef';

    private const DEFAULT_INPUT = ['project' => 'getting-started', 'template' => 'welcome', 'data' => ['name' => 'SDK Demo']];

    /**
     * @return iterable<string, array{string, string, array<string, mixed>}>
     */
    public static function renderCalls(): iterable
    {
        $queries = [
            'no parameter keeps the default input' => ['', self::DEFAULT_INPUT],
            'name' => ['?name=Ada', ['project' => 'getting-started', 'template' => 'welcome', 'data' => ['name' => 'Ada']]],
            'project and template' => ['?project=other&template=invoice', ['project' => 'other', 'template' => 'invoice', 'data' => ['name' => 'SDK Demo']]],
            'empty parameters keep the defaults' => ['?project=&template=&name=', self::DEFAULT_INPUT],
        ];
        foreach (['GET /render/pdf', 'GET /render/stream', 'POST /documents'] as $route) {
            foreach ($queries as $label => [$query, $input]) {
                [$method, $path] = explode(' ', $route);
                yield $route.': '.$label => [$method, $path.$query, $input];
            }
        }
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('renderCalls')]
    public function testRenderRoutesSendTheQueryAsTheSdkInput(string $method, string $uri, array $input): void
    {
        $call = $this->call($method, $uri, self::renderResponses());

        self::assertSame(200, $call['response']->getStatusCode(), $call['body']);
        self::assertSame('POST', $call['requests'][0]['method']);
        self::assertSame('/v1/render', $call['requests'][0]['target']);
        self::assertEquals($input, json_decode($call['requests'][0]['body'], true));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function downloadNames(): iterable
    {
        yield 'pdf, default template' => ['/render/pdf', 'welcome.pdf'];
        yield 'pdf, other template' => ['/render/pdf?template=invoice', 'invoice.pdf'];
        yield 'stream, default template' => ['/render/stream', 'welcome-streamed.pdf'];
        yield 'stream, other template' => ['/render/stream?template=invoice', 'invoice-streamed.pdf'];
    }

    #[DataProvider('downloadNames')]
    public function testTheDownloadIsNamedAfterTheTemplate(string $uri, string $filename): void
    {
        $call = $this->call('GET', $uri, self::renderResponses());

        self::assertSame(200, $call['response']->getStatusCode(), $call['body']);
        self::assertStringContainsString('filename='.$filename, (string) $call['response']->headers->get('Content-Disposition'));
    }

    public function testRenderFileSendsTheQueryAsTheSdkInput(): void
    {
        $dir = __DIR__.'/../../example-app/var/poli-page';
        $existed = is_dir($dir);
        $file = $dir.'/welcome.pdf';
        self::assertFileDoesNotExist($file, 'example-app/var holds a file of an earlier run');
        try {
            $call = $this->call('POST', '/render/file?name=Ada', self::renderResponses());

            self::assertSame(200, $call['response']->getStatusCode(), $call['body']);
            self::assertSame(8, json_decode($call['body'], true)['sizeBytes'] ?? null, $call['body']);
            self::assertEquals(
                ['project' => 'getting-started', 'template' => 'welcome', 'data' => ['name' => 'Ada']],
                json_decode($call['requests'][0]['body'], true),
            );
        } finally {
            @unlink($file);
            if (!$existed) {
                @rmdir($dir);
                @rmdir(\dirname($dir));
            }
        }
    }

    public function testUnknownTemplateAnswersTheTemplateNotFoundPayload(): void
    {
        $call = $this->call('GET', '/render/pdf?template=does-not-exist', [
            ['status' => 404, 'json' => ['error' => 'TEMPLATE_NOT_FOUND', 'detail' => 'Template "does-not-exist" not found', 'requestId' => 'req_404']],
        ]);

        self::assertSame(404, $call['response']->getStatusCode());
        self::assertSame('TEMPLATE_NOT_FOUND', json_decode($call['body'], true)['code'] ?? null, $call['body']);
        self::assertSame('does-not-exist', json_decode($call['requests'][0]['body'], true)['template']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int, string}> the mock API's answer to each attempt, the attempts, the message
     */
    public static function commandErrors(): iterable
    {
        $error = static fn (int $status, string $code): array => ['status' => $status, 'headers' => ['Retry-After' => '0'], 'json' => ['error' => $code, 'detail' => 'detail of '.$code]];

        yield 'bad key' => [$error(401, 'INVALID_API_KEY'), 1, 'check POLI_PAGE_API_KEY'];
        yield 'rate limit' => [$error(429, 'RATE_LIMIT_EXCEEDED'), 3, 'try again shortly'];
        yield 'rejected data' => [$error(400, 'VALIDATION_ERROR'), 1, 'Template or data rejected: detail of VALIDATION_ERROR'];
        yield 'no answer' => [['fault' => 'drop'], 3, 'Poli Page is unreachable'];
        yield 'any other error' => [$error(404, 'TEMPLATE_NOT_FOUND'), 1, 'TEMPLATE_NOT_FOUND: detail of TEMPLATE_NOT_FOUND'];
    }

    /**
     * @param array<string, mixed> $answer
     */
    #[DataProvider('commandErrors')]
    public function testTheRenderToFileCommandReportsAnSdkError(array $answer, int $attempts, string $message): void
    {
        [[$status, $display], $requests] = $this->againstMockApi(array_fill(0, $attempts, $answer), static function (Kernel $kernel): array {
            $command = new CommandTester((new Application($kernel))->find('app:demo:render-to-file'));

            return [$command->execute([]), $command->getDisplay()];
        });

        self::assertSame(Command::FAILURE, $status);
        // The error block wraps long lines.
        self::assertStringContainsString($message, self::normalize($display));
        self::assertCount($attempts, $requests);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function thumbnailQueries(): iterable
    {
        yield 'no parameter leaves the options to the API' => ['', []];
        yield 'width and format' => ['?width=600&format=webp', ['width' => 600, 'format' => 'webp']];
        yield 'lowest width' => ['?width=64&format=png', ['width' => 64, 'format' => 'png']];
        yield 'highest width' => ['?width=1200&format=jpeg', ['width' => 1200, 'format' => 'jpeg']];
        yield 'empty parameters count as absent' => ['?width=&format=', []];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('thumbnailQueries')]
    public function testThumbnailsPassWidthAndFormatToTheSdk(string $query, array $options): void
    {
        $call = $this->call('GET', '/documents/doc_1/thumbnails'.$query, [
            ['status' => 200, 'json' => ['thumbnails' => [['page' => 1, 'width' => 240, 'height' => 340, 'contentType' => 'image/png', 'data' => 'AAAA']]]],
        ]);

        self::assertSame(200, $call['response']->getStatusCode(), $call['body']);
        self::assertSame('/v1/documents/doc_1/thumbnails', $call['requests'][0]['target']);
        if ([] === $options) {
            // Read raw: decoded to an array, `{}` and `[]` are the same.
            self::assertSame('{}', $call['requests'][0]['body']);
        } else {
            self::assertSame(['thumbnails' => $options], json_decode($call['requests'][0]['body'], true));
        }
    }

    /**
     * @return iterable<string, array{string, string}> the query, the message
     */
    public static function invalidThumbnailQueries(): iterable
    {
        yield 'width below 64' => ['?width=63', 'width must be an integer from 64 to 1200'];
        yield 'width above 1200' => ['?width=1201', 'width must be an integer from 64 to 1200'];
        yield 'width not a number' => ['?width=wide', 'width must be an integer'];
        yield 'unknown format' => ['?format=gif', 'format must be one of: png, jpeg, webp'];
    }

    #[DataProvider('invalidThumbnailQueries')]
    public function testThumbnailsRejectAnInvalidQueryWithoutCallingTheApi(string $query, string $message): void
    {
        $call = $this->call('GET', '/documents/doc_1/thumbnails'.$query, []);

        self::assertSame(400, $call['response']->getStatusCode(), $call['body']);
        self::assertStringStartsWith('application/json', (string) $call['response']->headers->get('Content-Type'));
        self::assertSame(['code' => 'VALIDATION_ERROR', 'message' => $message, 'status' => 400, 'requestId' => null], json_decode($call['body'], true));
        self::assertSame([], $call['requests']);
    }

    public function testTheNotFoundRouteSendsItsEmptyDataAsAnObject(): void
    {
        $call = $this->call('GET', '/errors/not-found', [
            ['status' => 404, 'json' => ['error' => 'TEMPLATE_NOT_FOUND', 'detail' => 'Template "does-not-exist" not found', 'requestId' => 'req_404']],
        ]);

        // Read raw: decoded to an array, `{}` and `[]` are the same.
        self::assertStringContainsString('"data":{}', $call['requests'][0]['body']);
    }

    public function testTheRootAnswersTheKitPage(): void
    {
        $call = $this->call('GET', '/', []);

        self::assertSame(200, $call['response']->getStatusCode(), $call['body']);
        self::assertStringStartsWith('text/html', (string) $call['response']->headers->get('Content-Type'));
        self::assertSame(file_get_contents(self::APP.'/public/poli-demo/index.html'), $call['body']);
        self::assertFileDoesNotExist(self::APP.'/templates/demo.html', 'the old demo page is removed');
    }

    public function testTheManifestIsAnswered(): void
    {
        $call = $this->call('GET', '/demo-manifest.json', []);

        self::assertSame(200, $call['response']->getStatusCode(), $call['body']);
        self::assertStringStartsWith('application/json', (string) $call['response']->headers->get('Content-Type'));
        self::assertSame(self::manifest(), json_decode($call['body'], true));
    }

    public function testTheManifestNamesThePinnedPackage(): void
    {
        $manifest = self::manifest();
        $composer = json_decode((string) file_get_contents(self::APP.'/composer.json'), true);

        self::assertSame('Symfony', $manifest['framework']);
        self::assertSame('poli-page/sdk', $manifest['package']);
        self::assertSame(ltrim((string) preg_replace('/#.*$/', '', $composer['require']['poli-page/sdk']), '^~'), $manifest['version']);
        self::assertSame('https://poli-page.github.io/symfony/', $manifest['docs']);
    }

    /**
     * The SDK comes from sdk-php's repository, at the commit named in sdk.pin,
     * under the version that commit carries: `dev-main#<commit> as X.Y.Z`.
     * api-contract.pin is that commit's own.
     */
    public function testTheSdkIsInstalledFromThePinnedCommit(): void
    {
        $sha = trim((string) file_get_contents(self::APP.'/../sdk.pin'));
        self::assertSame($sha, InstalledVersions::getReference('poli-page/sdk'));
        self::assertFileEquals(InstalledVersions::getInstallPath('poli-page/sdk').'/api-contract.pin', self::APP.'/../api-contract.pin');

        $pin = 'dev-main#'.$sha.' as '.Version::VERSION;
        foreach (['/../composer.json', '/composer.json'] as $manifest) {
            $composer = json_decode((string) file_get_contents(self::APP.$manifest), true);
            self::assertSame($pin, $composer['require']['poli-page/sdk'], $manifest);
            self::assertContains(['type' => 'vcs', 'url' => 'https://github.com/poli-page/sdk-php'], $composer['repositories'] ?? [], $manifest);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function manifestCalls(): iterable
    {
        foreach (self::manifest()['calls'] as $call) {
            yield $call['id'] => [$call['id']];
        }
    }

    #[DataProvider('manifestCalls')]
    public function testEveryManifestCallShowsItsHandlersCode(string $id): void
    {
        $call = self::manifestCall($id);
        $route = '/#\[Route\(\''.preg_quote($call['route'], '/').'\', name: \'\w+\', methods: \[\''.$call['method'].'\'\]\)\]/';

        $handler = null;
        foreach (self::controllerSources() as $source) {
            if (1 === preg_match($route, $source, $match, \PREG_OFFSET_CAPTURE)) {
                // The handler runs from its #[Route] to the next one, or to the end of the class.
                $rest = substr($source, $match[0][1] + \strlen($match[0][0]));
                $next = strpos($rest, '#[Route(');
                $handler = false === $next ? $rest : substr($rest, 0, $next);
                break;
            }
        }

        self::assertNotNull($handler, $id.': no handler answers this method on this route');
        self::assertStringContainsString(self::normalize($call['code']), self::normalize($handler), $id.': its code is not in the handler of its route');
    }

    public function testTheManifestCoversEveryRouteOfTheApp(): void
    {
        $listed = array_map(static fn (array $call): string => $call['method'].' '.$call['route'], self::manifest()['calls']);
        preg_match_all('/#\[Route\(\'([^\']+)\', name: \'\w+\', methods: \[\'(\w+)\'\]\)\]/', self::controllerSource(), $routes, \PREG_SET_ORDER);
        $demoPage = static fn (array $route): bool => !\in_array($route[1], ['/', '/demo-manifest.json'], true);
        $declared = array_map(static fn (array $route): string => $route[2].' '.$route[1], array_values(array_filter($routes, $demoPage)));
        sort($declared);
        sort($listed);

        self::assertSame($declared, $listed);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function stampedFiles(): iterable
    {
        foreach (array_keys(self::stamp()['files']) as $file) {
            yield $file => [$file];
        }
    }

    #[DataProvider('stampedFiles')]
    public function testEveryKitFileMatchesItsStamp(string $file): void
    {
        self::assertSame(self::stamp()['files'][$file], hash_file('sha256', self::APP.'/public/poli-demo/'.$file), $file);
    }

    public function testTheKitHoldsNoFileTheStampDoesNotList(): void
    {
        $kit = self::APP.'/public/poli-demo';
        $found = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($kit, FilesystemIterator::SKIP_DOTS)) as $file) {
            $found[] = substr($file->getPathname(), \strlen($kit) + 1);
        }

        $expected = [...array_keys(self::stamp()['files']), 'STAMP.json'];
        sort($expected);
        sort($found);

        self::assertSame($expected, $found);
    }

    public function testTheStoreCallAnswersTheIdTheKitReads(): void
    {
        $call = $this->call('POST', '/documents', self::renderResponses());

        self::assertSame('doc_1', json_decode($call['body'], true)['id'] ?? null, $call['body']);
        // Read raw: decoded to an array, `{}` and `[]` are the same.
        self::assertStringContainsString('"metadata":{}', $call['body']);
    }

    public function testGetAnswersTheDescriptorAsJsonToAFetch(): void
    {
        $call = $this->call('GET', '/documents/doc_1', [self::renderResponses()[0]], ['HTTP_ACCEPT' => '*/*']);

        self::assertSame(200, $call['response']->getStatusCode(), $call['body']);
        $body = json_decode($call['body'], true);
        self::assertSame('doc_1', $body['id'] ?? null, $call['body']);
        self::assertSame('doc_1', $body['documentId'] ?? null, $call['body']);
        self::assertStringEndsWith('/pdf/doc_1', $body['presignedPdfUrl'] ?? '', $call['body']);
    }

    public function testGetRedirectsABrowserNavigationToThePresignedUrl(): void
    {
        $call = $this->call('GET', '/documents/doc_1', [self::renderResponses()[0]], ['HTTP_ACCEPT' => 'text/html,application/xhtml+xml,*/*;q=0.8']);

        self::assertSame(302, $call['response']->getStatusCode(), $call['body']);
        self::assertStringEndsWith('/pdf/doc_1', (string) $call['response']->headers->get('Location'));
    }

    public function testGetRedirectsAClientThatSendsNoAcceptHeader(): void
    {
        // KernelBrowser always adds a default Accept (text/html...): the request
        // must reach the kernel with the header removed to cover the null case.
        $request = Request::create('/documents/doc_1');
        $request->headers->remove('Accept');
        self::assertNull($request->headers->get('Accept'));

        $call = $this->call('GET', '/documents/doc_1', [self::renderResponses()[0]], request: $request);

        self::assertSame(302, $call['response']->getStatusCode(), $call['body']);
        self::assertStringEndsWith('/pdf/doc_1', (string) $call['response']->headers->get('Location'));
    }

    public function testThePreviewRouteAnswersTheRenderedHtml(): void
    {
        $call = $this->call('GET', '/render/preview?name=Ada', [
            ['status' => 200, 'headers' => ['Content-Type' => 'text/html; charset=utf-8', 'X-Document-Page-Count' => '1'], 'text' => '<p>Ada</p>'],
        ]);

        self::assertSame(200, $call['response']->getStatusCode(), $call['body']);
        self::assertSame('<p>Ada</p>', $call['body']);
        self::assertSame('POST /v1/preview', $call['requests'][0]['method'].' '.$call['requests'][0]['target']);
        self::assertSame(['name' => 'Ada'], json_decode($call['requests'][0]['body'], true)['data'] ?? null);
    }

    public function testTheProofRouteAnswersTheJwsAndTheHashes(): void
    {
        $call = $this->call('GET', '/documents/doc_1/proof', [
            ['status' => 200, 'json' => [
                'jws' => 'a.b.c',
                'proof' => [
                    'iss' => 'https://api.poli.page', 'iat' => 1796380000, 'type' => 'poli-page.document-proof', 'version' => 1,
                    'document' => ['id' => 'doc_1', 'organizationId' => 'org_1', 'projectId' => null, 'projectSlug' => null, 'templateSlug' => null, 'environment' => 'sandbox', 'createdAt' => '2026-01-01T00:00:00Z', 'pageCount' => 1, 'sizeBytes' => 8, 'format' => 'A4', 'state' => 'available'],
                    'hashes' => ['pdfSha256' => str_repeat('a', 64), 'dataSha256' => null, 'bundleHash' => null],
                    'engineVersion' => '0.18.0',
                ],
            ]],
        ]);

        self::assertSame(200, $call['response']->getStatusCode(), $call['body']);
        $body = json_decode($call['body'], true);
        self::assertSame('a.b.c', $body['jws'] ?? null, $call['body']);
        self::assertSame('available', $body['proof']['document']['state'] ?? null, $call['body']);
        self::assertSame(str_repeat('a', 64), $body['proof']['hashes']['pdfSha256'] ?? null, $call['body']);
        self::assertSame('/v1/documents/doc_1/proof', $call['requests'][0]['target']);
    }

    public function testTheVerifyRouteSendsTheHashOfTheDocument(): void
    {
        $hash = str_repeat('b', 64);
        $descriptor = [...self::renderResponses()[0]['json'], 'sha256' => $hash];
        $call = $this->call('GET', '/documents/doc_1/verify', [
            ['status' => 200, 'json' => $descriptor],
            ['status' => 200, 'json' => ['matches' => [['documentId' => 'doc_1', 'projectSlug' => null, 'templateSlug' => null, 'environment' => 'sandbox', 'createdAt' => '2026-01-01T00:00:00Z', 'state' => 'available']]]],
        ]);

        self::assertSame(200, $call['response']->getStatusCode(), $call['body']);
        $body = json_decode($call['body'], true);
        self::assertSame('doc_1', $body['matches'][0]['documentId'] ?? null, $call['body']);
        self::assertSame(['sha256' => $hash], json_decode($call['requests'][1]['body'], true));
    }

    public function testTheVerifyRouteAnswers409ForADocumentWithoutAHash(): void
    {
        $call = $this->call('GET', '/documents/doc_1/verify', [self::renderResponses()[0]]);

        self::assertSame(409, $call['response']->getStatusCode(), $call['body']);
        self::assertSame('NO_HASH', json_decode($call['body'], true)['code'] ?? null, $call['body']);
        self::assertCount(1, $call['requests']);
    }

    public function testTheWhoamiRouteAnswersTheKeyAndTheOrganization(): void
    {
        $call = $this->call('GET', '/me', [
            ['status' => 200, 'json' => [
                'auth' => ['mode' => 'api-key', 'keyType' => 'standard', 'environment' => 'sandbox', 'role' => null, 'expiresAt' => null, 'projects' => null, 'serviceAccount' => null],
                'key' => ['id' => 'key_1', 'name' => 'Billing', 'prefix' => 'pp_sandbox_', 'preview' => 'pp_sandbox_3f9a...d7e8', 'createdAt' => '2026-01-01T00:00:00Z', 'lastUsedAt' => null],
                'org' => ['id' => 'org_1', 'slug' => 'acme', 'name' => 'Acme', 'tier' => 'pro', 'lifecycleStatus' => 'active'],
                'user' => null,
            ]],
        ]);

        self::assertSame(200, $call['response']->getStatusCode(), $call['body']);
        $body = json_decode($call['body'], true);
        self::assertSame('api-key', $body['auth']['mode'] ?? null, $call['body']);
        self::assertSame('Billing', $body['key']['name'] ?? null, $call['body']);
        self::assertSame('acme', $body['org']['slug'] ?? null, $call['body']);
        self::assertSame('/v1/me', $call['requests'][0]['target']);
    }

    public function testThumbnailsAnswerTheDataTheKitReads(): void
    {
        $call = $this->call('GET', '/documents/doc_1/thumbnails', [
            ['status' => 200, 'json' => ['thumbnails' => [['page' => 1, 'width' => 240, 'height' => 340, 'contentType' => 'image/png', 'data' => 'AAAA']]]],
        ]);

        self::assertSame('AAAA', json_decode($call['body'], true)[0]['data'] ?? null, $call['body']);
    }

    /**
     * @return array{framework: string, package: string, version: string, docs: string, calls: list<array<string, mixed>>}
     */
    private static function manifest(): array
    {
        return json_decode((string) file_get_contents(self::APP.'/public/demo-manifest.json'), true, 512, \JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private static function manifestCall(string $id): array
    {
        foreach (self::manifest()['calls'] as $call) {
            if ($call['id'] === $id) {
                return $call;
            }
        }
        throw new LogicException($id);
    }

    /**
     * @return array{source: string, files: array<string, string>}
     */
    private static function stamp(): array
    {
        return json_decode((string) file_get_contents(self::APP.'/public/poli-demo/STAMP.json'), true, 512, \JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<string> the source of each controller
     */
    private static function controllerSources(): array
    {
        $files = glob(self::APP.'/src/Controller/*.php');

        return array_map(static fn (string $file): string => (string) file_get_contents($file), false === $files ? [] : $files);
    }

    private static function controllerSource(): string
    {
        return implode("\n", self::controllerSources());
    }

    private static function normalize(string $code): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $code));
    }

    /**
     * The mock API's answers to a render: the stored document, then the PDF it points at.
     *
     * @return list<array<string, mixed>>
     */
    private static function renderResponses(): array
    {
        return [
            ['status' => 200, 'json' => [
                'documentId' => 'doc_1',
                'organizationId' => 'org_1',
                'environment' => 'sandbox',
                'format' => 'A4',
                'pageCount' => 1,
                'sizeBytes' => 8,
                'createdAt' => '2026-01-01T00:00:00Z',
                'presignedPdfUrl' => '{{mock}}/pdf/doc_1',
                'expiresAt' => '2026-01-02T00:00:00Z',
            ]],
            ['status' => 200, 'headers' => ['Content-Type' => 'application/pdf'], 'base64' => base64_encode('%PDF-1.7')],
        ];
    }

    /**
     * @param list<array<string, mixed>> $responses the mock API's answers, one per request
     * @param array<string, string>      $server    the request's server parameters (headers as HTTP_*)
     * @param Request|null               $request   a prepared request handed to the kernel as is, bypassing KernelBrowser's default headers
     *
     * @return array{response: Response, body: string, requests: list<array{method: string, target: string, authorization: ?string, idempotencyKey: ?string, body: string}>}
     */
    private function call(string $method, string $uri, array $responses, array $server = [], ?Request $request = null): array
    {
        [[$response, $body], $requests] = $this->againstMockApi($responses, function (Kernel $kernel) use ($method, $uri, $server, $request): array {
            if (null !== $request) {
                $response = $kernel->handle($request);
            } else {
                $client = new KernelBrowser($kernel);
                $client->request($method, $uri, server: $server);
                $response = $client->getResponse();
            }

            return [$response, $this->body($response)];
        });

        return ['response' => $response, 'body' => $body, 'requests' => $requests];
    }

    /**
     * Runs $run on the example app, booted against a mock API.
     *
     * @template T
     *
     * @param list<array<string, mixed>> $responses the mock API's answers, one per request
     * @param Closure(Kernel): T         $run
     *
     * @return array{T, list<array{method: string, target: string, authorization: ?string, idempotencyKey: ?string, body: string}>} what $run returned, and the requests the mock API got
     */
    private function againstMockApi(array $responses, Closure $run): array
    {
        $mock = new MockServer(json_decode(json_encode($responses, \JSON_THROW_ON_ERROR), false, 512, \JSON_THROW_ON_ERROR));
        try {
            $this->setEnv('POLI_PAGE_API_KEY', self::API_KEY);
            $this->setEnv('POLI_PAGE_BASE_URL', $mock->origin);
            $kernel = self::bootExampleApp();
            try {
                $result = $run($kernel);
            } finally {
                $kernel->shutdown();
            }
        } finally {
            $recording = $mock->stop();
        }
        self::assertSame([], $recording['problems'], 'The mock server could not answer as the case says');

        return [$result, $recording['requests']];
    }

    private function body(Response $response): string
    {
        if ($response instanceof StreamedResponse) {
            ob_start();
            $response->sendContent();

            return (string) ob_get_clean();
        }

        return (string) $response->getContent();
    }
}
