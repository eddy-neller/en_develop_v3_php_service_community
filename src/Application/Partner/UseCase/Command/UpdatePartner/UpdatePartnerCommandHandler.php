<?php

declare(strict_types=1);

namespace App\Application\Partner\UseCase\Command\UpdatePartner;

use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Partner\ReadModel\PartnerItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Partner\Exception\PartnerNotFoundException;
use App\Domain\Partner\Exception\PartnerTitleAlreadyUsedException;
use App\Domain\Partner\Model\Partner;
use App\Domain\Partner\ValueObject\PartnerDescription;
use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\Partner\ValueObject\PartnerOwnerId;
use App\Domain\Partner\ValueObject\PartnerTitle;
use App\Domain\Partner\ValueObject\PartnerUrl;
use App\Domain\SharedKernel\ValueObject\Slug;

final readonly class UpdatePartnerCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private PartnerRepositoryInterface $repository,
        private SlugGeneratorInterface $slugGenerator,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(UpdatePartnerCommand $command): PartnerItem
    {
        $partnerId = PartnerId::fromString($command->partnerId);
        $title = null !== $command->title ? PartnerTitle::fromString($command->title) : null;
        $slug = $title instanceof PartnerTitle ? $this->slugGenerator->generate($title->toString()) : null;
        $url = null !== $command->url ? PartnerUrl::fromString($command->url) : null;
        $description = null !== $command->description ? PartnerDescription::fromTranslations($command->description) : null;
        $ownerId = null !== $command->ownerId ? PartnerOwnerId::fromString($command->ownerId) : null;

        $partner = $this->transactional->transactional(
            function () use ($partnerId, $title, $slug, $url, $description, $ownerId, $command): Partner {
                $partner = $this->repository->findById($partnerId);

                if (!$partner instanceof Partner) {
                    throw new PartnerNotFoundException();
                }

                if ($title instanceof PartnerTitle && $slug instanceof Slug && $this->repository->isTitleOrSlugTaken($title, $slug, $partnerId)) {
                    throw new PartnerTitleAlreadyUsedException();
                }

                $now = $this->clock->now();

                $partner->revise($title, $slug, $url, $description, $now);

                if ($ownerId instanceof PartnerOwnerId) {
                    $partner->changeOwner($ownerId, $now);
                }

                if (true === $command->published) {
                    $partner->publish($now);
                } elseif (false === $command->published) {
                    $partner->unpublish($now);
                }

                $this->repository->save($partner);
                $this->eventBus->publishAll($partner->releaseEvents());

                return $partner;
            },
        );

        return PartnerItem::fromPartner($partner);
    }
}
