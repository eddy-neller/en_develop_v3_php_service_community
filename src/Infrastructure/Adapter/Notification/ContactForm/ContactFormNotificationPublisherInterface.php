<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Notification\ContactForm;

use App\Domain\ContactForm\Event\ContactFormSubmittedEvent;

/**
 * Transmet un message du formulaire de contact au service qui enverra l'e-mail.
 *
 * Contrat interne à Infrastructure, pas un Port : seul un handler de Domain Event s'en sert, aucun
 * cas d'usage (même règle que `ProcessedEventLedgerInterface`).
 *
 * Une implémentation **lève une exception** quand la transmission échoue : le message reste alors
 * dans l'outbox, et Messenger le représente.
 *
 * TODO(Notification) : l'implémentation réelle publiera un fait versionné sur un topic SNS, que le
 * futur service Notification consommera depuis sa file SQS (`docs/contact_form.md`).
 */
interface ContactFormNotificationPublisherInterface
{
    public function publish(ContactFormSubmittedEvent $event): void;
}
