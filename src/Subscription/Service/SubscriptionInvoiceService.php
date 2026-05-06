<?php

declare(strict_types=1);
namespace App\Subscription\Service;

use App\Shared\Entity\Organisation;
use App\Subscription\Entity\Subscription;
use App\Subscription\Entity\SubscriptionInvoice;
use App\Subscription\Repository\SubscriptionInvoiceRepository;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

class SubscriptionInvoiceService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Environment $twig,
        private string $pdfDirectory
    ) {}

    public function getUserInvoices(User $user): array
    {
        return $this->entityManager->getRepository(SubscriptionInvoice::class)
            ->findByUser($user);
    }

    public function createInvoice(
        float $amount,
        string $currency,
        ?User $user = null,
        ?Organisation $organisation = null,
    ): SubscriptionInvoice {
        /** @var SubscriptionInvoiceRepository $repository */
        $repository = $this->entityManager->getRepository(SubscriptionInvoice::class);
        $year = (new \DateTimeImmutable())->format('Y');
        $nextNumber = $repository->getNextInvoiceNumber($year);

        $invoice = new SubscriptionInvoice();
        $invoice->setAmount($amount);
        $invoice->setCurrency($currency);
        $invoice->setInvoiceNumber(sprintf('%s%06d', $year, $nextNumber));

        if ($organisation) {
            $invoice->setOrganisation($organisation);
        } else {
            $invoice->setUser($user);
        }

        $this->entityManager->persist($invoice);
        $this->entityManager->flush();

        return $invoice;
    }

    public function createInvoiceFromSubscription(Subscription $subscription, ?User $user, ?Organisation $organisation): SubscriptionInvoice
    {
        $amount = $subscription->getAmount();
        $currency = $subscription->getCurrency();

        return $this->createInvoice($amount, $currency, $user, $organisation);
    }

    public function canAccessInvoice(string $invoiceNumber, User $user): bool
    {
        /** @var SubscriptionInvoiceRepository $repository */
        $repository = $this->entityManager->getRepository(SubscriptionInvoice::class);
        $invoice = $repository->findOneBy(['invoiceNumber' => $invoiceNumber]);

        if (!$invoice) {
            return false;
        }

        // Check if invoice belongs to user directly
        if ($invoice->getUser() === $user) {
            return true;
        }

        // Check if user is billing contact for the organization
        $organization = $invoice->getOrganisation();
        if ($organization && $organization->getBillingContact() === $user) {
            return true;
        }

        return false;
    }

    public function generatePdf(string $invoiceNumber, User $user): string
    {
        if (!$this->canAccessInvoice($invoiceNumber, $user)) {
            throw new AccessDeniedException('You do not have access to this invoice');
        }

        $invoice = $this->entityManager->getRepository(SubscriptionInvoice::class)
            ->findOneBy(['invoiceNumber' => $invoiceNumber]);

        // Configure Dompdf
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isPhpEnabled', true);

        $dompdf = new Dompdf($options);

        // Generate HTML for PDF
        $html = $this->twig->render('invoice/pdf.html.twig', [
            'invoice' => $invoice,
            'user' => $user
        ]);

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4');
        $dompdf->render();

        // Save PDF to file
        $output = $dompdf->output();
        $pdfPath = $this->pdfDirectory . '/' . $invoiceNumber . '.pdf';
        file_put_contents($pdfPath, $output);

        return $pdfPath;
    }
}
