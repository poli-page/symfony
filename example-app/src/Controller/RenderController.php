<?php

declare(strict_types=1);

namespace App\Controller;

// #region imports
use PoliPage\PoliPage;
use PoliPage\RenderInput;
use PoliPage\Symfony\Http\PoliPageResponseFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

use function PoliPage\renderToFile;
// #endregion imports

// Why: Symfony before 7.3 does not make a class with #[Route] methods a controller service.
#[AsController]
final class RenderController
{
    // #region pdf
    public function __construct(
        private readonly PoliPage $poliPage,
        private readonly PoliPageResponseFactory $factory,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * Demo step 1: render->pdf() — fetch PDF bytes into memory.
     */
    #[Route('/render/pdf', name: 'render_pdf', methods: ['GET'])]
    public function pdf(Request $request): Response
    {
        $input = $this->input($request);
        $pdf = $this->poliPage->render->pdf($input);

        return $this->factory->bytes($pdf, $input->template.'.pdf');
    }
    // #endregion pdf

    // #region stream
    /**
     * Demo step 2: render->pdfStream() — get a PSR-7 stream of PDF bytes.
     */
    #[Route('/render/stream', name: 'render_stream', methods: ['GET'])]
    public function stream(Request $request): Response
    {
        $input = $this->input($request);
        $stream = $this->poliPage->render->pdfStream($input);

        return $this->factory->stream($stream, $input->template.'-streamed.pdf');
    }
    // #endregion stream

    /**
     * Demo step 3: renderToFile() — stream the PDF straight to disk, memory-bounded.
     */
    #[Route('/render/file', name: 'render_file', methods: ['POST'])]
    public function renderFile(Request $request): JsonResponse
    {
        $output = $this->projectDir.'/var/poli-page/welcome.pdf';
        if (!is_dir(\dirname($output))) {
            mkdir(\dirname($output), 0o775, true);
        }

        renderToFile($this->poliPage, $this->input($request), $output);

        return new JsonResponse([
            'path' => $output,
            'sizeBytes' => filesize($output) ?: 0,
        ]);
    }

    /**
     * Demo step 4: render->document() — store the document, return descriptor as JSON.
     */
    #[Route('/documents', name: 'document_create', methods: ['POST'])]
    public function createDocument(Request $request): JsonResponse
    {
        $descriptor = $this->poliPage->render->document($this->input($request));

        return new JsonResponse([
            // `id` is the key the demo page reads to unlock the calls that need a stored document.
            'id' => $descriptor->documentId,
            // The descriptor's public properties; its metadata is a wrapper around the values.
            ...get_object_vars($descriptor),
            'metadata' => (object) $descriptor->metadata->toArray(),
        ]);
    }

    /**
     * Demo step 4b: render->preview() — the rendered HTML, without storing a document.
     */
    #[Route('/render/preview', name: 'render_preview', methods: ['GET'])]
    public function preview(Request $request): Response
    {
        $result = $this->poliPage->render->preview($this->input($request));

        return $this->factory->preview($result);
    }

    // #region input
    /**
     * The demo's input: the query's `project`, `template` and `name` (the
     * `data.name` field), each defaulting when absent or empty.
     */
    private function input(Request $request): RenderInput
    {
        return new RenderInput(
            project: self::param($request, 'project', 'getting-started'),
            template: self::param($request, 'template', 'welcome'),
            data: ['name' => self::param($request, 'name', 'SDK Demo')],
        );
    }

    private static function param(Request $request, string $key, string $default): string
    {
        $value = $request->query->getString($key);

        return '' === $value ? $default : $value;
    }
    // #endregion input
}
