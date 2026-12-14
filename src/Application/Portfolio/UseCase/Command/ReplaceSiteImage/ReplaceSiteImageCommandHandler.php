<?php

declare(strict_types=1);

namespace App\Application\Portfolio\UseCase\Command\ReplaceSiteImage;

use App\Application\Portfolio\Port\SiteImageStorageInterface;
use App\Application\Portfolio\Port\SiteImageUrlResolverInterface;
use App\Application\Portfolio\Port\SiteImageValidatorInterface;
use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Portfolio\ReadModel\SiteItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Portfolio\Exception\SiteNotFoundException;
use App\Domain\Portfolio\Model\Site;
use App\Domain\Portfolio\ValueObject\SiteId;
use Exception;

/**
 * Le dépôt dans le bucket se fait **hors** transaction : c'est un appel réseau, borné à 30 s, qu'on
 * ne tient pas sous verrou. Il précède le commit, si bien qu'un échec de la transaction laisse un
 * objet que rien ne référence : il est retiré aussitôt. L'ancienne image n'est supprimée qu'une
 * fois le changement validé.
 */
final readonly class ReplaceSiteImageCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private SiteRepositoryInterface $repository,
        private SiteImageValidatorInterface $imageValidator,
        private SiteImageStorageInterface $imageStorage,
        private SiteImageUrlResolverInterface $imageUrlResolver,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(ReplaceSiteImageCommand $command): SiteItem
    {
        $siteId = SiteId::fromString($command->siteId);
        $this->imageValidator->validate($command->imageFile);

        $imageName = $this->imageStorage->store($command->imageFile);

        try {
            $replacement = $this->transactional->transactional(function () use ($siteId, $imageName): array {
                $site = $this->repository->findById($siteId);

                if (!$site instanceof Site) {
                    throw new SiteNotFoundException();
                }

                $previousImageName = $site->getImageName();
                $site->replaceImage($imageName, $this->clock->now());

                $this->repository->save($site);
                $this->eventBus->publishAll($site->releaseEvents());

                return ['previousImageName' => $previousImageName, 'site' => $site];
            });
        } catch (Exception $exception) {
            $this->imageStorage->remove($imageName);

            throw $exception;
        }

        if (null !== $replacement['previousImageName']) {
            $this->imageStorage->remove($replacement['previousImageName']);
        }

        return SiteItem::fromSite($replacement['site'], $this->imageUrlResolver->resolve($imageName));
    }
}
