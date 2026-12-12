<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

// Why: Symfony before 7.3 does not make a class with #[Route] methods a controller service.
#[AsController]
final class DemoController
{
    /**
     * The shared demo page. Its own files (poli-demo/) are served as static
     * files from public/; the page is also answered here so `/` works on any server.
     */
    #[Route('/', name: 'demo_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->file('poli-demo/index.html', 'text/html; charset=utf-8');
    }

    /**
     * The calls the page lists, with the code of each handler.
     */
    #[Route('/demo-manifest.json', name: 'demo_manifest', methods: ['GET'])]
    public function manifest(): Response
    {
        return $this->file('demo-manifest.json', 'application/json');
    }

    private function file(string $path, string $contentType): Response
    {
        $content = file_get_contents(\dirname(__DIR__, 2).'/public/'.$path);
        if (false === $content) {
            return new Response($path.' missing', 500);
        }

        return new Response($content, 200, ['Content-Type' => $contentType]);
    }
}
