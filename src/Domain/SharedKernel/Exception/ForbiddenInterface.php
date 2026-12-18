<?php

declare(strict_types=1);

namespace App\Domain\SharedKernel\Exception;

use Throwable;

/**
 * Marque un refus fondé sur la ressource elle-même : l'appelant a le bon rôle, mais pas sur
 * celle-ci (un modérateur sur l'image d'un autre). Mappée sur 403 à la frontière.
 *
 * Le contrôle de rôle reste à la Presentation (`security:`) ; celui-ci ne peut se faire qu'une fois
 * la ressource chargée, donc dans le cas d'usage.
 */
interface ForbiddenInterface extends Throwable
{
}
