<?php

declare(strict_types=1);
namespace App\Subscription\Controller;

use App\Shared\Response\ApiResponseTrait;
use App\Subscription\Service\SubscriptionInvoiceService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use OpenApi\Attributes as OA;

/**
 * API controller for user invoices.
 * All endpoints require authentication.
 */
#[Route('/api/v1/user/invoices', name: 'api.user.invoice.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'User - Invoices', description: 'Endpoints for managing user invoices')]
class UserInvoiceController extends AbstractController
{
    use ApiResponseTrait;
    public function __construct(private SubscriptionInvoiceService $invoiceService)
    {}

    #[Route('', name: 'list', methods: ['GET'])]
    #[OA\Get(summary: 'List user invoices')]
    public function list(): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return $this->unauthorizedResponse();
        }
        $invoices = $this->invoiceService->getUserInvoices($user);

        return $this->json([
            'invoices' => array_map(fn($invoice) => [
                'id' => $invoice->getId(),
                'invoiceNumber' => $invoice->getInvoiceNumber(),
                'amount' => $invoice->getAmount(),
                'currency' => $invoice->getCurrency(),
                'date' => $invoice->getCreatedAt()->format('F d, Y'),
                'organization' => $invoice->getOrganisation() ? [
                    'id' => $invoice->getOrganisation()->getId(),
                    'name' => $invoice->getOrganisation()->getName()
                ] : null
            ], $invoices)
        ]);
    }

    #[Route('/{invoiceNumber}/pdf', name: 'pdf', methods: ['GET'])]
    #[Route('/{invoiceNumber}/download', name: 'download', methods: ['GET'])]
    #[OA\Get(summary: 'Download invoice PDF')]
    public function downloadPdf(string $invoiceNumber): Response
    {
        $user = $this->getUser();
        if (!$user) {
            return $this->unauthorizedResponse();
        }
        $pdfPath = $this->invoiceService->generatePdf($invoiceNumber, $user);

        return $this->file($pdfPath, $invoiceNumber . '.pdf');
    }
}
