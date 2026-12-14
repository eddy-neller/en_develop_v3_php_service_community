<?php

declare(strict_types=1);

namespace App\Application\Portfolio\UseCase\Command\RecordSiteClick;

use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Domain\Portfolio\Exception\SiteNotFoundException;
use App\Domain\Portfolio\ValueObject\SiteId;

/**
 * Un clic d'un visiteur sur le lien d'un site publié.
 *
 * Volontairement **sans agrégat ni événement** : la route est anonyme, et charger puis verrouiller
 * l'agrégat à chaque clic, ou écrire une ligne d'outbox par clic, ferait payer au service le prix
 * d'un compteur. L'incrément est une seule requête atomique, sans perte sous concurrence, qui ne
 * touche que les sites publiés.
 *
 * Conséquence assumée : aucun fait, donc aucune purge de cache. `nbClic` peut avoir jusqu'au TTL
 * des queries (une heure) de retard dans les lectures ; un compteur de popularité le tolère, et un
 * clic anonyme ne doit pas pouvoir vider le cache du portfolio.
 */
final readonly class RecordSiteClickCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private SiteRepositoryInterface $repository,
    ) {
    }

    public function handle(RecordSiteClickCommand $command): void
    {
        if (!$this->repository->incrementClickCount(SiteId::fromString($command->siteId))) {
            throw new SiteNotFoundException();
        }
    }
}
