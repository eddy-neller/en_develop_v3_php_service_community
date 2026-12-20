<?php

declare(strict_types=1);

namespace App\Domain\Contact\Event;

use App\Domain\Contact\ValueObject\ContactId;
use App\Domain\SharedKernel\Event\DomainEventInterface;

/**
 * Fait métier survenu dans le carnet de contacts.
 *
 * Un consommateur qui réagit à tout le module — l'invalidation de cache, `DomainEventCacheTags` —
 * se type sur ce marqueur au lieu d'énumérer les événements : un événement ajouté plus tard ne peut
 * pas être oublié.
 */
interface ContactDomainEventInterface extends DomainEventInterface
{
    public function getContactId(): ContactId;
}
