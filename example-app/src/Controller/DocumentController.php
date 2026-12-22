<?php

declare(strict_types=1);

namespace App\Controller;

use PoliPage\PoliPage;
use PoliPage\RenderInput;
use PoliPage\Symfony\Http\PoliPageResponseFactory;
use PoliPage\ThumbnailOptions;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

// Why: Symfony before 7.3 does not make a class with #[Route] methods a controller service.
#[AsController]
final class DocumentController
{
    private const MIN_WIDTH = 64;

    private const MAX_WIDTH = 1200;

    private const FORMATS = ['png', 'jpeg', 'webp'];

    public function __construct(
        private readonly PoliPage $poliPage,
        private readonly PoliPageResponseFactory $factory,
    ) {
    }

    /**
     * Demo step 5: documents->get(id) — fresh descriptor + presigned URL. A
     * client that sends no Accept header or asks for
     * text/html (a browser navigation) gets a 302 to the presigned URL. Any other
     * client, the demo page's fetch (its Accept is a wildcard) among them, gets the descriptor as
     * JSON: a fetch cannot follow a cross-origin redirect to the presigned URL
     * (S3 sends no CORS headers), so it could not complete the call.
     */
    #[Route('/documents/{id}', name: 'document_get', methods: ['GET'])]
    public function get(string $id, Request $request): Response
    {
        $descriptor = $this->poliPage->documents->get($id);

        $accept = $request->headers->get('Accept');
        if (null === $accept || str_contains($accept, 'text/html')) {
            return $this->factory->documentRedirect($descriptor);
        }

        return new JsonResponse([
            'id' => $descriptor->documentId,
            'documentId' => $descriptor->documentId,
            'pageCount' => $descriptor->pageCount,
            'sizeBytes' => $descriptor->sizeBytes,
            'environment' => $descriptor->environment,
            'expiresAt' => $descriptor->expiresAt,
            'presignedPdfUrl' => $descriptor->presignedPdfUrl,
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    /**
     * Demo step 6: documents->thumbnails(id, opts). The query's `width`
     * (64 to 1200, default 240) and `format` (png, jpeg or webp, default: the
     * API's) are passed on, an empty value meaning the default; a value out of
     * range answers 400.
     */
    #[Route('/documents/{id}/thumbnails', name: 'document_thumbnails', methods: ['GET'])]
    public function thumbnails(string $id, Request $request): JsonResponse
    {
        // An empty value counts as absent, as in RenderController: a form sends empty fields.
        $rawWidth = $request->query->getString('width');
        $width = '' === $rawWidth ? 240 : filter_var($rawWidth, \FILTER_VALIDATE_INT);
        if (!\is_int($width) || $width < self::MIN_WIDTH || $width > self::MAX_WIDTH) {
            return $this->badRequest(\sprintf('width must be an integer from %d to %d', self::MIN_WIDTH, self::MAX_WIDTH));
        }
        $format = $request->query->getString('format');
        $format = '' === $format ? null : $format;
        if (null !== $format && !\in_array($format, self::FORMATS, true)) {
            return $this->badRequest('format must be one of: '.implode(', ', self::FORMATS));
        }

        $thumbnails = $this->poliPage->documents->thumbnails($id, new ThumbnailOptions(width: $width, format: $format));

        return new JsonResponse([
            'count' => \count($thumbnails),
            'thumbnails' => array_map(static fn ($t) => [
                'page' => $t->page,
                'width' => $t->width,
                'height' => $t->height,
                'contentType' => $t->contentType,
                'data' => $t->data,
            ], $thumbnails),
        ]);
    }

    /**
     * Demo step 7: documents->preview(id).
     */
    #[Route('/documents/{id}/preview', name: 'document_preview', methods: ['GET'])]
    public function preview(string $id): Response
    {
        $result = $this->poliPage->documents->preview($id);

        return $this->factory->preview($result);
    }

    /**
     * Demo step 7b: documents->proof(id) — the signed proof of the document's generation.
     * The SDK does not check the JWS signature: verify it against the API's JWKS.
     */
    #[Route('/documents/{id}/proof', name: 'document_proof', methods: ['GET'])]
    public function proof(string $id): JsonResponse
    {
        $result = $this->poliPage->documents->proof($id);
        $proof = $result->proof;

        return new JsonResponse([
            'jws' => $result->jws,
            'state' => $proof->document->state,
            'pdfSha256' => $proof->hashes->pdfSha256,
            'dataSha256' => $proof->hashes->dataSha256,
            'engineVersion' => $proof->engineVersion,
            'issuedAt' => $proof->iat,
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    /**
     * Demo step 7c: documents->verify(sha256) — finds the stored documents whose PDF has the
     * hash of this document. A document with no recorded hash answers 409.
     */
    #[Route('/documents/{id}/verify', name: 'document_verify', methods: ['GET'])]
    public function verify(string $id): JsonResponse
    {
        $descriptor = $this->poliPage->documents->get($id);
        if (null === $descriptor->sha256) {
            return new JsonResponse(['code' => 'NO_HASH', 'message' => 'the document has no recorded SHA-256', 'status' => Response::HTTP_CONFLICT], Response::HTTP_CONFLICT);
        }

        $result = $this->poliPage->documents->verify($descriptor->sha256);

        return new JsonResponse([
            'sha256' => $descriptor->sha256,
            'matches' => array_map(static fn ($m) => [
                'documentId' => $m->documentId,
                'state' => $m->state,
                'environment' => $m->environment,
                'projectSlug' => $m->projectSlug,
                'templateSlug' => $m->templateSlug,
                'createdAt' => $m->createdAt,
            ], $result->matches),
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    /**
     * Demo step 8: documents->delete(id).
     */
    #[Route('/documents/{id}', name: 'document_delete', methods: ['DELETE'])]
    public function delete(string $id): Response
    {
        $this->poliPage->documents->delete($id);

        return new Response('', Response::HTTP_NO_CONTENT);
    }

    /**
     * Demo step 9: error handling. Renders a template that does not exist; the
     * API answers 404 TEMPLATE_NOT_FOUND and the bundle's exception listener
     * turns the uncaught PoliPageException into its toPayload() body with status 404.
     */
    #[Route('/errors/not-found', name: 'error_not_found', methods: ['GET'])]
    public function notFound(): Response
    {
        $pdf = $this->poliPage->render->pdf(new RenderInput(
            project: 'getting-started',
            template: 'does-not-exist',
            data: ['name' => 'Symfony'],
        ));

        return $this->factory->bytes($pdf, 'does-not-exist.pdf');
    }

    private function badRequest(string $message): JsonResponse
    {
        return new JsonResponse(['code' => 'BAD_REQUEST', 'message' => $message, 'status' => Response::HTTP_BAD_REQUEST], Response::HTTP_BAD_REQUEST);
    }
}
