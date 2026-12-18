<?php

declare(strict_types=1);

namespace App\Domain\Jukebox\Event;

use App\Domain\SharedKernel\Event\DomainEventInterface;

/**
 * Fait métier survenu dans le jukebox, sur une catégorie ou un morceau.
 *
 * Un consommateur qui réagit à tout le contexte se type sur ce marqueur au lieu d'énumérer les
 * événements : un événement ajouté plus tard ne peut pas être oublié.
 */
interface JukeboxDomainEventInterface extends DomainEventInterface
{
}
