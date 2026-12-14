<?php

declare(strict_types=1);

namespace App\Application\Portfolio\UseCase\Command\UpdateSite;

use App\Application\Portfolio\Port\SiteImageUrlResolverInterface;
use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Portfolio\ReadModel\SiteItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Portfolio\Exception\SiteNotFoundException;
use App\Domain\Portfolio\Exception\SiteTitleAlreadyUsedException;
use App\Domain\Portfolio\Model\Site;
use App\Domain\Portfolio\ValueObject\SiteDate;
use App\Domain\Portfolio\ValueObject\SiteDescription;
use App\Domain\Portfolio\ValueObject\SiteId;
use App\Domain\Portfolio\ValueObject\SiteRole;
use App\Domain\Portfolio\ValueObject\SiteTechnology;
use App\Domain\Portfolio\ValueObject\SiteTitle;
use App\Domain\Portfolio\ValueObject\SiteUrl;

final readonly class UpdateSiteCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private SiteRepositoryInterface $repository,
        private SiteImageUrlResolverInterface $imageUrlResolver,
        private SlugGeneratorInterface $slugGenerator,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(UpdateSiteCommand $command): SiteItem
    {
        $siteId = SiteId::fromString($command->siteId);
        $title = null !== $command->title ? SiteTitle::fromString($command->title) : null;
        $slug = $title instanceof SiteTitle ? $this->slugGenerator->generate($title->toString()) : null;
        $url = null !== $command->url ? SiteUrl::fromString($command->url) : null;
        $date = null !== $command->date ? SiteDate::fromString($command->date) : null;
        $role = null !== $command->role ? SiteRole::fromTranslations($command->role) : null;
        $technology = null !== $command->technology ? SiteTechnology::fromString($command->technology) : null;
        $description = null !== $command->description ? SiteDescription::fromTranslations($command->description) : null;

        $site = $this->transactional->transactional(
            function () use ($siteId, $title, $slug, $url, $date, $role, $technology, $description, $command): Site {
                $site = $this->repository->findById($siteId);

                if (!$site instanceof Site) {
                    throw new SiteNotFoundException();
                }

                if ($title instanceof SiteTitle && $slug instanceof \App\Domain\SharedKernel\ValueObject\Slug && $this->repository->isTitleOrSlugTaken($title, $slug, $siteId)) {
                    throw new SiteTitleAlreadyUsedException();
                }

                $now = $this->clock->now();

                $site->revise($title, $slug, $url, $date, $role, $technology, $description, $now);

                if (true === $command->published) {
                    $site->publish($now);
                } elseif (false === $command->published) {
                    $site->unpublish($now);
                }

                $this->repository->save($site);
                $this->eventBus->publishAll($site->releaseEvents());

                return $site;
            },
        );

        return SiteItem::fromSite($site, $this->imageUrlResolver->resolve($site->getImageName()));
    }
}
