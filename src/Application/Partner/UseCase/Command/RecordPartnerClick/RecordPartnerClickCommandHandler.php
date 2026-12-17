<?php

declare(strict_types=1);

namespace App\Application\Partner\UseCase\Command\RecordPartnerClick;

use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Domain\Partner\Exception\PartnerNotFoundException;
use App\Domain\Partner\ValueObject\PartnerId;

/**
 * Un clic d'un visiteur sur le lien d'un partenaire publié.
 *
 * Volontairement **sans agrégat ni événement** : la route est anonyme, et charger puis verrouiller
 * l'agrégat à chaque clic, ou écrire une ligne d'outbox par clic, ferait payer au service le prix
 * d'un compteur. L'incrément est une seule requête atomique, sans perte sous concurrence, qui ne
 * touche que les partenaires publiés.
 *
 * Conséquence assumée : aucun fait, donc aucune purge de cache. `nbClic` peut avoir jusqu'au TTL
 * des queries (une heure) de retard dans les lectures ; un compteur de popularité le tolère, et un
 * clic anonyme ne doit pas pouvoir vider le cache des partenaires.
 */
final readonly class RecordPartnerClickCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private PartnerRepositoryInterface $repository,
    ) {
    }

    public function handle(RecordPartnerClickCommand $command): void
    {
        if (!$this->repository->incrementClickCount(PartnerId::fromString($command->partnerId))) {
            throw new PartnerNotFoundException();
        }
    }
}
