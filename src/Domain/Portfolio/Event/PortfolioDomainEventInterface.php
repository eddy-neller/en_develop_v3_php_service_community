<?php

declare(strict_types=1);

namespace App\Domain\Portfolio\Event;

use App\Domain\Portfolio\ValueObject\SiteId;
use App\Domain\SharedKernel\Event\DomainEventInterface;

/**
 * Fait métier survenu dans le portfolio.
 *
 * Un consommateur qui réagit à tout le contexte — l'invalidation de cache, `DomainEventCacheTags` —
 * se type sur ce marqueur au lieu d'énumérer les événements : un événement ajouté plus tard ne peut
 * pas être oublié.
 */
interface PortfolioDomainEventInterface extends DomainEventInterface
{
    public function getSiteId(): SiteId;
}
