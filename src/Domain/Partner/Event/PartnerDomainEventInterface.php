<?php

declare(strict_types=1);

namespace App\Domain\Partner\Event;

use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\SharedKernel\Event\DomainEventInterface;

/**
 * Fait métier survenu sur un partenaire.
 *
 * Un consommateur qui réagit à tout le contexte — l'invalidation de cache, `DomainEventCacheTags` —
 * se type sur ce marqueur au lieu d'énumérer les événements : un événement ajouté plus tard ne peut
 * pas être oublié.
 */
interface PartnerDomainEventInterface extends DomainEventInterface
{
    public function getPartnerId(): PartnerId;
}
