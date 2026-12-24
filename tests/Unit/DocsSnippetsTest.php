<?php

declare(strict_types=1);

namespace PoliPage\Symfony\Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The PHP code of the README and the docs pages comes from example-app/. CI does
 * not build the docs site, so a snippet the example app no longer holds is
 * caught here rather than when the site is deployed.
 */
final class DocsSnippetsTest extends TestCase
{
    private const ROOT = __DIR__.'/../..';

    private const PAGES = 'docs/src/content/docs';

    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesWithoutInlinePhp(): iterable
    {
        yield 'README' => ['README.md'];
        foreach (['concepts/client-access', 'concepts/responses', 'getting-started/install', 'getting-started/quick-start', 'production/errors'] as $page) {
            yield $page => [self::PAGES.'/'.$page.'.mdx'];
        }
    }

    #[DataProvider('pagesWithoutInlinePhp')]
    public function testThePageHoldsNoInlinePhpFence(string $page): void
    {
        self::assertDoesNotMatchRegularExpression('/^\s*(```|~~~)\s*php\b/m', self::read($page));
    }

    /**
     * Each `?raw` import of an example app file in a docs page, and each region
     * the page takes from it; each link of the README to such a file.
     *
     * @return iterable<string, array{string, ?string}>
     */
    public static function snippets(): iterable
    {
        preg_match_all('/\]\(example-app\/([^)#]+[^)#\/])\)/', self::read('README.md'), $links);
        foreach ($links[1] as $file) {
            yield 'README.md: '.$file => [$file, null];
        }

        $pages = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::ROOT.'/'.self::PAGES, FilesystemIterator::SKIP_DOTS));
        foreach ($pages as $page) {
            $source = (string) file_get_contents($page->getPathname());
            preg_match_all('/^import (\w+) from \'@example\/([^\']+)\?raw\';$/m', $source, $imports, \PREG_SET_ORDER);
            foreach ($imports as [, $name, $file]) {
                yield $page->getBasename().': '.$file => [$file, null];
                preg_match_all('/region\('.$name.', \'([\w-]+)\'\)/', $source, $regions);
                foreach ($regions[1] as $region) {
                    yield $page->getBasename().': '.$file.' '.$region => [$file, $region];
                }
            }
        }
    }

    #[DataProvider('snippets')]
    public function testTheExampleAppHoldsTheSnippet(string $file, ?string $region): void
    {
        self::assertFileExists(self::ROOT.'/example-app/'.$file);
        if (null !== $region) {
            self::assertMatchesRegularExpression(
                '/^ *\/\/ #region '.$region.'\n.*^ *\/\/ #endregion '.$region.'$/ms',
                self::read('example-app/'.$file),
            );
        }
    }

    private static function read(string $path): string
    {
        return (string) file_get_contents(self::ROOT.'/'.$path);
    }
}
