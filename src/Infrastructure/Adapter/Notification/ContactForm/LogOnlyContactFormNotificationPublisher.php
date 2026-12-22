<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Notification\ContactForm;

use App\Domain\ContactForm\Event\ContactFormSubmittedEvent;
use Psr\Log\LoggerInterface;

/**
 * Tient la place de la publication vers le service Notification, qui n'existe pas encore : le
 * message n'est transmis à personne, et aucun e-mail n'est envoyé (décision du 2026-12-22).
 *
 * Ne journalise que des identifiants. **Jamais** le nom, l'adresse, l'objet ni le corps du message :
 * ce sont des données personnelles, et un log est lu par bien plus de monde qu'une boîte mail.
 */
final readonly class LogOnlyContactFormNotificationPublisher implements ContactFormNotificationPublisherInterface
{
    public function __construct(
        private LoggerInterface $logger,
    ) {
    }

    public function publish(ContactFormSubmittedEvent $event): void
    {
        $this->logger->notice('Contact form message not forwarded: no notification service yet', [
            'event' => $event->eventName(),
            'event_id' => $event->eventId(),
            'aggregate_id' => $event->aggregateId(),
        ]);
    }
}
