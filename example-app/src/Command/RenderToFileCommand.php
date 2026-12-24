<?php

declare(strict_types=1);

namespace App\Command;

// #region command
// #region imports
use PoliPage\Exception\AuthenticationException;
use PoliPage\Exception\BadRequestException;
use PoliPage\Exception\ConnectionException;
use PoliPage\Exception\RateLimitException;
use PoliPage\PoliPage;
use PoliPage\PoliPageException;
use PoliPage\RenderInput;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function PoliPage\renderToFile;
// #endregion imports

/**
 * Demo step 3: the renderToFile() free function from src/render_to_file.php.
 * In an `app:` namespace to avoid colliding with the bundle's own
 * poli-page:render command.
 */
#[AsCommand(name: 'app:demo:render-to-file', description: 'Demo of the free renderToFile() helper from the SDK.')]
final class RenderToFileCommand extends Command
{
    public function __construct(private readonly PoliPage $client)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $path = sys_get_temp_dir().'/poli-page-demo-file.pdf';

        // #region catch
        // The bundle's exception listener answers HTTP requests only: a command catches for itself.
        try {
            renderToFile($this->client, new RenderInput(
                project: 'getting-started',
                template: 'welcome',
                data: ['name' => 'renderToFile demo'],
            ), $path);
        } catch (AuthenticationException) {
            $io->error('Poli Page rejected the API key: check POLI_PAGE_API_KEY.');

            return Command::FAILURE;
        } catch (RateLimitException) {
            $io->error('Rate limit exceeded: try again shortly.');

            return Command::FAILURE;
        } catch (BadRequestException $e) {
            $io->error('Template or data rejected: '.$e->getMessage());

            return Command::FAILURE;
        } catch (ConnectionException $e) {
            // A network failure or a timeout, once the SDK's retries are spent.
            $io->error('Poli Page is unreachable: '.$e->getMessage());

            return Command::FAILURE;
        } catch (PoliPageException $e) {
            $io->error($e->errorCode.': '.$e->getMessage());

            return Command::FAILURE;
        }
        // #endregion catch

        $io->success(\sprintf('Wrote PDF to %s (%d bytes).', $path, filesize($path) ?: 0));

        return Command::SUCCESS;
    }
}
// #endregion command
