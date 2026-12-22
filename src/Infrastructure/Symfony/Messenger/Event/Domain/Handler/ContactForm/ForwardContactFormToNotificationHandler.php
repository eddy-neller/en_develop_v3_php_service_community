<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\Messenger\Event\Domain\Handler\ContactForm;

use App\Domain\ContactForm\Event\ContactFormSubmittedEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Transmettra au service Notification un message du formulaire de contact, une fois sorti de
 * l'outbox. Ce service n'existe pas encore : aujourd'hui, le message n'est transmis à personne et
 * aucun e-mail n'est envoyé (décision du 2026-12-22) ; le handler ne fait que le journaliser.
 *
 * Ne journalise que des identifiants. **Jamais** le nom, l'adresse, l'objet ni le corps du message :
 * ce sont des données personnelles, et un log est lu par bien plus de monde qu'une boîte mail.
 *
 * TODO(Notification) : publier ici un fait versionné sur un topic SNS, que le futur service
 * Notification consommera depuis sa file SQS (`docs/contact_form.md`). Une publication qui échoue
 * devra lever, pour que Messenger la retente depuis l'outbox.
 */
#[AsMessageHandler(bus: 'event.bus', sign: true)]
final readonly class ForwardContactFormToNotificationHandler
{
    public function __construct(
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ContactFormSubmittedEvent $event): void
    {
        $this->logger->notice('Contact form message not forwarded: no notification service yet', [
            'event' => $event->eventName(),
            'event_id' => $event->eventId(),
            'aggregate_id' => $event->aggregateId(),
        ]);
    }
}
