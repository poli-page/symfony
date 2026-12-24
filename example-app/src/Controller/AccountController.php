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

        return new JsonResponse($identity, headers: ['Cache-Control' => 'private, no-store']);
    }
}
