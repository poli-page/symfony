<?php

declare(strict_types=1);

namespace PoliPage\Symfony\Tests\Contract;

use App\Kernel;
use Composer\Autoload\ClassLoader;
use PHPUnit\Framework\Attributes\After;

/**
 * Boots the example app in example-app/ (its Kernel, config/ and controllers)
 * for the contract tests, with the cache and logs of the run kept out of
 * example-app/var, and restores the env vars a test set.
 */
trait BootsExampleApp
{
    /** The kernel's cache and logs, shared by the tests: the env vars are read at runtime. */
    private static ?string $varDir = null;

    /** @var array<string, array{server: mixed, env: mixed, getenv: string|false}> */
    private array $savedEnv = [];

    private static function bootExampleApp(): Kernel
    {
        foreach (ClassLoader::getRegisteredLoaders() as $loader) {
            $loader->addPsr4('App\\', __DIR__.'/../../example-app/src/');
            break;
        }
        foreach (self::varDirs() as $name => $dir) {
            $_SERVER[$name] = $dir;
        }
        // example-app/.env sets APP_SECRET; nothing here loads .env files.
        $_SERVER['APP_SECRET'] ??= 'contract-test';

        // Not `test`: there the app answers the SDK with its own fake HTTP client.
        $kernel = new Kernel('prod', false);
        $kernel->boot();

        return $kernel;
    }

    /**
     * The env vars that keep the cache and logs of the run out of example-app/var.
     *
     * @return array<string, string>
     */
    private static function varDirs(): array
    {
        if (null === self::$varDir) {
            self::$varDir = sys_get_temp_dir().'/poli-contract-symfony-'.bin2hex(random_bytes(6));
            register_shutdown_function(static fn () => self::removeDir((string) self::$varDir));
        }

        return [
            'APP_CACHE_DIR' => self::$varDir.'/cache',
            'APP_BUILD_DIR' => self::$varDir.'/build',
            'APP_SHARE_DIR' => self::$varDir.'/share',
            'APP_LOG_DIR' => self::$varDir.'/log',
        ];
    }

    private function setEnv(string $name, string $value): void
    {
        $this->savedEnv[$name] ??= ['server' => $_SERVER[$name] ?? null, 'env' => $_ENV[$name] ?? null, 'getenv' => getenv($name)];
        $_SERVER[$name] = $value;
        $_ENV[$name] = $value;
        putenv($name.'='.$value);
    }

    #[After]
    protected function restoreEnv(): void
    {
        foreach ($this->savedEnv as $name => $saved) {
            if (null === $saved['server']) {
                unset($_SERVER[$name]);
            } else {
                $_SERVER[$name] = $saved['server'];
            }
            if (null === $saved['env']) {
                unset($_ENV[$name]);
            } else {
                $_ENV[$name] = $saved['env'];
            }
            putenv(false === $saved['getenv'] ? $name : $name.'='.$saved['getenv']);
        }
        $this->savedEnv = [];
    }

    private static function removeDir(string $dir): void
    {
        $items = is_dir($dir) ? scandir($dir) : false;
        foreach (false === $items ? [] : array_diff($items, ['.', '..']) as $item) {
            $path = $dir.'/'.$item;
            is_dir($path) && !is_link($path) ? self::removeDir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
