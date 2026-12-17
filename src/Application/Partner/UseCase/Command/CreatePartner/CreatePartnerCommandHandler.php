<?php

declare(strict_types=1);

namespace App\Application\Partner\UseCase\Command\CreatePartner;

use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Partner\ReadModel\PartnerItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Partner\Exception\InvalidPartnerOwnerException;
use App\Domain\Partner\Exception\PartnerTitleAlreadyUsedException;
use App\Domain\Partner\Model\Partner;
use App\Domain\Partner\ValueObject\PartnerDescription;
use App\Domain\Partner\ValueObject\PartnerOwnerId;
use App\Domain\Partner\ValueObject\PartnerTitle;
use App\Domain\Partner\ValueObject\PartnerUrl;

/**
 * Proposition d'un partenaire. Il naît toujours en attente, même proposé par un administrateur :
 * publier est une décision à part (`UpdatePartnerCommandHandler`).
 *
 * L'existence du compte n'est pas vérifiée : il vit chez `service_identity`, et le membre qui vient
 * de s'inscrire peut proposer avant que son inscription soit arrivée ici par le bus.
 */
final readonly class CreatePartnerCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private PartnerRepositoryInterface $repository,
        private SlugGeneratorInterface $slugGenerator,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(CreatePartnerCommand $command): PartnerItem
    {
        // Toutes les entrées sont validées avant qu'un identifiant soit tiré.
        $ownerId = PartnerOwnerId::fromString($command->ownerId ?? throw InvalidPartnerOwnerException::missing());
        $title = PartnerTitle::fromString($command->title);
        $url = PartnerUrl::fromString($command->url);
        $description = PartnerDescription::fromTranslations($command->description);
        $slug = $this->slugGenerator->generate($title->toString());

        $partner = Partner::create(
            id: $this->repository->nextIdentity(),
            ownerId: $ownerId,
            title: $title,
            slug: $slug,
            url: $url,
            description: $description,
            now: $this->clock->now(),
        );

        $this->transactional->transactional(function () use ($partner): void {
            if ($this->repository->isTitleOrSlugTaken($partner->getTitle(), $partner->getSlug())) {
                throw new PartnerTitleAlreadyUsedException();
            }

            $this->repository->add($partner);
            $this->eventBus->publishAll($partner->releaseEvents());
        });

        // Un partenaire neuf n'a pas encore d'image : elle se dépose ensuite, par sa propre route.
        return PartnerItem::fromPartner($partner);
    }
}
