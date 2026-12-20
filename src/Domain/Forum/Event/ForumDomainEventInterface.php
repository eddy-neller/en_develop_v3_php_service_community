<?php

declare(strict_types=1);

namespace App\Domain\Forum\Event;

use App\Domain\SharedKernel\Event\DomainEventInterface;

/**
 * Fait métier survenu dans le forum, sur une catégorie, un sujet ou un message.
 *
 * Un consommateur qui réagit à tout le module se type sur ce marqueur au lieu d'énumérer les
 * événements : un événement ajouté plus tard ne peut pas être oublié.
 */
interface ForumDomainEventInterface extends DomainEventInterface
{
}
