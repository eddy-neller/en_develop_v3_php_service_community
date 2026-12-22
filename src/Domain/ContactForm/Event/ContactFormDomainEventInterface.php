<?php

declare(strict_types=1);

namespace App\Domain\ContactForm\Event;

use App\Domain\ContactForm\ValueObject\ContactFormMessageId;
use App\Domain\SharedKernel\Event\DomainEventInterface;

/**
 * Fait métier survenu dans le formulaire de contact.
 *
 * Un consommateur qui réagit à tout le module — l'invalidation de cache, `DomainEventCacheTags` —
 * se type sur ce marqueur au lieu d'énumérer les événements : un événement ajouté plus tard ne peut
 * pas être oublié.
 */
interface ContactFormDomainEventInterface extends DomainEventInterface
{
    public function getContactFormMessageId(): ContactFormMessageId;
}
