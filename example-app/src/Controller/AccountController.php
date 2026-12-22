<?php

declare(strict_types=1);

namespace App\Controller;

use PoliPage\PoliPage;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

// Why: Symfony before 7.3 does not make a class with #[Route] methods a controller service.
#[AsController]
final class AccountController
{
    public function __construct(private readonly PoliPage $poliPage)
    {
    }

    /**
     * Demo step 10: auth->whoami() — the authentication of the API key, the key and its organization.
     */
    #[Route('/me', name: 'auth_whoami', methods: ['GET'])]
    public function whoami(): JsonResponse
    {
        $identity = $this->poliPage->auth->whoami();

        return new JsonResponse([
            'mode' => $identity->auth->mode,
            'keyType' => $identity->auth->keyType,
            'environment' => $identity->auth->environment,
            'expiresAt' => $identity->auth->expiresAt,
            'key' => null === $identity->key ? null : [
                'id' => $identity->key->id,
                'name' => $identity->key->name,
                'preview' => $identity->key->preview,
            ],
            'org' => null === $identity->org ? null : [
                'id' => $identity->org->id,
                'slug' => $identity->org->slug,
                'name' => $identity->org->name,
                'tier' => $identity->org->tier,
            ],
        ], headers: ['Cache-Control' => 'private, no-store']);
    }
}
