<?php

declare(strict_types=1);

namespace App\Controller;

// #region imports
use PoliPage\PoliPage;
use PoliPage\RenderInput;
use PoliPage\Symfony\Http\PoliPageResponseFactory;
use PoliPage\ThumbnailOptions;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
// #endregion imports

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

    // #region redirect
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
    // #endregion redirect

    /**
     * Demo step 6: documents->thumbnails(id, opts). The query's `width`
     * (64 to 1200) and `format` (png, jpeg or webp) are passed on; an absent or
     * empty value is not sent, so the API's default applies. An invalid value
     * answers 400 VALIDATION_ERROR.
     */
    #[Route('/documents/{id}/thumbnails', name: 'document_thumbnails', methods: ['GET'])]
    public function thumbnails(string $id, Request $request): JsonResponse
    {
        // An empty value counts as absent, as in RenderController: a form sends empty fields.
        $rawWidth = $request->query->getString('width');
        $width = '' === $rawWidth ? null : filter_var($rawWidth, \FILTER_VALIDATE_INT);
        if (false === $width) {
            return $this->validationError('width must be an integer');
        }
        if (null !== $width && ($width < self::MIN_WIDTH || $width > self::MAX_WIDTH)) {
            return $this->validationError(\sprintf('width must be an integer from %d to %d', self::MIN_WIDTH, self::MAX_WIDTH));
        }
        $format = $request->query->getString('format');
        $format = '' === $format ? null : $format;
        if (null !== $format && !\in_array($format, self::FORMATS, true)) {
            return $this->validationError('format must be one of: '.implode(', ', self::FORMATS));
        }

        $thumbnails = $this->poliPage->documents->thumbnails($id, new ThumbnailOptions(width: $width, format: $format));

        return new JsonResponse($thumbnails);
    }

    // #region preview
    /**
     * Demo step 7: documents->preview(id).
     */
    #[Route('/documents/{id}/preview', name: 'document_preview', methods: ['GET'])]
    public function preview(string $id): Response
    {
        $result = $this->poliPage->documents->preview($id);

        return $this->factory->preview($result);
    }
    // #endregion preview

    /**
     * Demo step 7b: documents->proof(id) — the signed proof of the document's generation.
     * The SDK does not check the JWS signature: verify it against the API's JWKS.
     */
    #[Route('/documents/{id}/proof', name: 'document_proof', methods: ['GET'])]
    public function proof(string $id): JsonResponse
    {
        $result = $this->poliPage->documents->proof($id);

        return new JsonResponse($result, headers: ['Cache-Control' => 'private, no-store']);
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

        return new JsonResponse($result, headers: ['Cache-Control' => 'private, no-store']);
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
            data: [],
        ));

        return $this->factory->bytes($pdf, 'does-not-exist.pdf');
    }

    private function validationError(string $message): JsonResponse
    {
        return new JsonResponse(['code' => 'VALIDATION_ERROR', 'message' => $message, 'status' => Response::HTTP_BAD_REQUEST, 'requestId' => null], Response::HTTP_BAD_REQUEST);
    }
}
