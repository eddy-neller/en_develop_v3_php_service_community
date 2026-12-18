<?php

declare(strict_types=1);

namespace App\Domain\Gallery\Event;

use App\Domain\SharedKernel\Event\DomainEventInterface;

/**
 * Fait métier survenu dans la galerie, sur une catégorie ou une image.
 *
 * Un consommateur qui réagit à tout le contexte se type sur ce marqueur au lieu d'énumérer les
 * événements : un événement ajouté plus tard ne peut pas être oublié.
 */
interface GalleryDomainEventInterface extends DomainEventInterface
{
}
