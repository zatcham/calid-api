<?php

declare(strict_types=1);

namespace App\Subscription\Controller;

use App\Subscription\Service\StripePaymentService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use OpenApi\Attributes as OA;
use App\Shared\Webhook\WebhookSignatureVerifier;

/**
 * Webhook controller for Stripe payment integration.
 * PUBLIC ENDPOINT: Receives webhook callbacks from Stripe.
 * Security is handled by Stripe signature validation.
 */
#[Route('/api/v1/webhook/stripe')]
#[OA\Tag(name: 'Webhooks', description: 'Endpoints for handling webhook callbacks from external services')]
class StripeWebhookController extends AbstractController
{
    public function __construct(
        private readonly StripePaymentService $stripePaymentService,
        private readonly LoggerInterface $logger,
        private readonly WebhookSignatureVerifier $signatureVerifier,
    ) {
    }

    /**
     * PUBLIC ENDPOINT: Handles incoming Stripe webhook callbacks.
     * Security is validated via Stripe-Signature header.
     */
    #[Route('', name: 'api_stripe_webhook', methods: ['POST'])]
    #[OA\Post(description: 'Endpoint for Stripe webhook callbacks')]
    public function handleWebhook(Request $request): Response
    {
        $payload = $request->getContent();
        $signature = $request->headers->get('Stripe-Signature');

        if (!$signature) {
            $this->logger->warning('Stripe webhook received without signature');
            return new JsonResponse(['error' => 'Missing signature'], Response::HTTP_BAD_REQUEST);
        }

        try {
            if (!$this->signatureVerifier->verify($payload, $signature, (string) $_ENV['STRIPE_WEBHOOK_SECRET'])) {
                return new JsonResponse(['error' => 'Invalid signature'], Response::HTTP_BAD_REQUEST);
            }

            $this->stripePaymentService->handleWebhook($payload, $signature);
            return new JsonResponse(['status' => 'success'], Response::HTTP_OK);
        } catch (\RuntimeException $e) {
            $this->logger->error('Stripe webhook processing failed', [
                'error' => $e->getMessage(),
            ]);
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        } catch (\Exception $e) {
            $this->logger->error('Unexpected error processing Stripe webhook', [
                'error' => $e->getMessage(),
            ]);
            return new JsonResponse(['error' => 'Internal server error'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
