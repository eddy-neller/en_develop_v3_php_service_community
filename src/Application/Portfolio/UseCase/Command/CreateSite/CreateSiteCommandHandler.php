<?php

declare(strict_types=1);

namespace App\Application\Portfolio\UseCase\Command\CreateSite;

use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Portfolio\ReadModel\SiteItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Portfolio\Exception\SiteTitleAlreadyUsedException;
use App\Domain\Portfolio\Model\Site;
use App\Domain\Portfolio\ValueObject\SiteDate;
use App\Domain\Portfolio\ValueObject\SiteDescription;
use App\Domain\Portfolio\ValueObject\SiteRole;
use App\Domain\Portfolio\ValueObject\SiteTechnology;
use App\Domain\Portfolio\ValueObject\SiteTitle;
use App\Domain\Portfolio\ValueObject\SiteUrl;

final readonly class CreateSiteCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private SiteRepositoryInterface $repository,
        private SlugGeneratorInterface $slugGenerator,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(CreateSiteCommand $command): SiteItem
    {
        // Toutes les entrées sont validées avant qu'un identifiant soit tiré.
        $title = SiteTitle::fromString($command->title);
        $url = SiteUrl::fromString($command->url);
        $date = SiteDate::fromString($command->date);
        $role = SiteRole::fromTranslations($command->role);
        $technology = SiteTechnology::fromString($command->technology);
        $description = SiteDescription::fromTranslations($command->description);
        $slug = $this->slugGenerator->generate($title->toString());
        $now = $this->clock->now();

        $site = Site::create(
            id: $this->repository->nextIdentity(),
            title: $title,
            slug: $slug,
            url: $url,
            date: $date,
            role: $role,
            technology: $technology,
            description: $description,
            now: $now,
        );

        if ($command->published) {
            $site->publish($now);
        }

        $this->transactional->transactional(function () use ($site): void {
            if ($this->repository->isTitleOrSlugTaken($site->getTitle(), $site->getSlug())) {
                throw new SiteTitleAlreadyUsedException();
            }

            $this->repository->add($site);
            $this->eventBus->publishAll($site->releaseEvents());
        });

        // Un site neuf n'a pas encore d'image : elle se dépose ensuite, par sa propre route.
        return SiteItem::fromSite($site, null);
    }
}
