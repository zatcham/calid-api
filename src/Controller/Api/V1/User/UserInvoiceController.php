<?php
namespace App\Controller\Api\V1\User;

use App\Service\SubscriptionInvoiceService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/user/invoices', name: 'api.user.invoice.')]
class UserInvoiceController extends AbstractController
{
    public function __construct(private SubscriptionInvoiceService $invoiceService)
    {}

    #[Route('/?', name: 'list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $user = $this->getUser();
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

    #[Route('/{invoiceNumber}/pdf', name: 'invoice_pdf', methods: ['GET'])]
    public function downloadPdf(string $invoiceNumber): Response
    {
        $user = $this->getUser();
        $pdfPath = $this->invoiceService->generatePdf($invoiceNumber, $user);

        return $this->file($pdfPath, $invoiceNumber . '.pdf');
    }
}
