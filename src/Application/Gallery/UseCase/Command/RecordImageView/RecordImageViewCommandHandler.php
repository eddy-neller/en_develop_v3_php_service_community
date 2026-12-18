<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Command\RecordImageView;

use App\Application\Gallery\Port\ImageRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Domain\Gallery\Exception\ImageNotFoundException;
use App\Domain\Gallery\ValueObject\ImageId;

/**
 * Une vue d'image par un visiteur.
 *
 * Volontairement **sans agrégat ni événement**, comme les clics du portfolio et des partenaires :
 * la route est anonyme, et charger l'agrégat ou écrire une ligne d'outbox à chaque vue ferait payer
 * au service le prix d'un compteur. L'incrément est une seule requête atomique.
 *
 * Conséquence assumée : aucun fait, donc aucune purge de cache. `nbView` peut avoir jusqu'au TTL
 * des queries (une heure) de retard dans les lectures, et une vue anonyme ne peut pas vider le cache
 * de la galerie.
 */
final readonly class RecordImageViewCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ImageRepositoryInterface $images,
    ) {
    }

    public function handle(RecordImageViewCommand $command): void
    {
        if (!$this->images->incrementViewCount(ImageId::fromString($command->imageId))) {
            throw new ImageNotFoundException();
        }
    }
}
