<?php

declare(strict_types=1);

namespace App\Tests;

use Nyholm\Psr7\Response;
use PoliPage\Exception\NotFoundException;
use PoliPage\PoliPage;
use PoliPage\RenderInput;
use PoliPage\Symfony\Http\PoliPageResponseFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class InvoiceRenderTest extends KernelTestCase
{
    public function testAMissingTemplateThrowsNotFound(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $http = $container->get(FakeHttpClient::class);
        $http->queue(new Response(404, ['Content-Type' => 'application/json', 'x-request-id' => 'req_123'], json_encode([
            'code' => 'TEMPLATE_NOT_FOUND',
            'message' => "Template 'invoice' not found in project 'billing'.",
        ], JSON_THROW_ON_ERROR)));

        try {
            $container->get(PoliPage::class)->render->pdf(new RenderInput(
                project: 'billing',
                template: 'invoice',
                data: ['invoiceNumber' => 'INV-001'],
            ));
            self::fail('Expected a NotFoundException.');
        } catch (NotFoundException $e) {
            self::assertSame('TEMPLATE_NOT_FOUND', $e->errorCode);
            self::assertSame('req_123', $e->requestId);
        }
    }

    public function testTheFactorySetsThePdfHeaders(): void
    {
        $response = (new PoliPageResponseFactory())->bytes('%PDF-1.7', 'invoice-INV-001.pdf');

        self::assertSame('application/pdf', $response->headers->get('Content-Type'));
        self::assertStringContainsString('invoice-INV-001.pdf', (string) $response->headers->get('Content-Disposition'));
    }
}
