<?php

declare(strict_types=1);

namespace App\Shared\Notification\Channel;

use App\Shared\Notification\NotificationMessage;
use App\Shared\Notification\NotificationRecipient;
use App\Shared\Notification\NotificationResult;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Twig\Environment;

/**
 * Email notification channel using Symfony Mailer.
 * Templates are loaded from templates/notifications/email/{template}.html.twig
 */
final class EmailChannel implements NotificationChannelInterface
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly Environment $twig,
        private readonly string $fromAddress,
        private readonly string $fromName = 'Calid Notifications',
        private readonly bool $enabled = true,
    ) {}

    public function send(NotificationMessage $message, NotificationRecipient $recipient): NotificationResult
    {
        if (!$this->isEnabled()) {
            return NotificationResult::skipped($this->getName(), 'Channel is disabled');
        }

        if (!$recipient->canReceiveOn($this->getName())) {
            return NotificationResult::skipped($this->getName(), 'Recipient has no email address');
        }

        try {
            $templatePath = sprintf('notifications/email/%s.html.twig', $message->template);

            // Check if template exists, fall back to default
            if (!$this->twig->getLoader()->exists($templatePath)) {
                $templatePath = 'notifications/email/default.html.twig';
            }

            $email = (new TemplatedEmail())
                ->from(new Address($this->fromAddress, $this->fromName))
                ->to($recipient->email)
                ->subject($message->subject)
                ->htmlTemplate($templatePath)
                ->context(array_merge($message->context, [
                    'subject' => $message->subject,
                    'body' => $message->getRenderedBody(),
                    'severity' => $message->severity,
                    'category' => $message->category,
                    'metadata' => $message->metadata,
                ]));

            $this->mailer->send($email);

            return NotificationResult::success(
                channel: $this->getName(),
                messageId: null,
                metadata: ['to' => $recipient->email],
            );
        } catch (TransportExceptionInterface $e) {
            return NotificationResult::failure(
                channel: $this->getName(),
                error: $e->getMessage(),
                metadata: ['to' => $recipient->email],
            );
        }
    }

    public function supports(NotificationMessage $message): bool
    {
        return $message->requestsChannel($this->getName());
    }

    public function getName(): string
    {
        return 'email';
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }
}
