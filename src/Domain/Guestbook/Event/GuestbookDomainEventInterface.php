<?php

declare(strict_types=1);

namespace App\Domain\Guestbook\Event;

use App\Domain\Guestbook\ValueObject\SignatureId;
use App\Domain\SharedKernel\Event\DomainEventInterface;

/**
 * Fait métier survenu dans le livre d'or.
 *
 * Un consommateur qui réagit à tout le contexte — l'invalidation de cache, `DomainEventCacheTags` —
 * se type sur ce marqueur au lieu d'énumérer les événements : un événement ajouté plus tard ne peut
 * pas être oublié.
 */
interface GuestbookDomainEventInterface extends DomainEventInterface
{
    public function getSignatureId(): SignatureId;
}
