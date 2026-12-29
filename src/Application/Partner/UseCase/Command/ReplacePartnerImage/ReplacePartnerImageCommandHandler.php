<?php

declare(strict_types=1);

namespace App\Application\Partner\UseCase\Command\ReplacePartnerImage;

use App\Application\Partner\Port\PartnerImageStorageInterface;
use App\Application\Partner\Port\PartnerImageValidatorInterface;
use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Partner\ReadModel\PartnerItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Partner\Exception\PartnerNotFoundException;
use App\Domain\Partner\Model\Partner;
use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\Partner\ValueObject\PartnerOwnerId;
use Exception;

/**
 * Le dépôt dans le bucket se fait **hors** transaction : c'est un appel réseau, borné à 30 s, qu'on
 * ne tient pas sous verrou. Il précède le commit, si bien qu'un échec de la transaction laisse un
 * objet que rien ne référence : il est retiré aussitôt, droit refusé compris. L'ancienne image n'est
 * supprimée qu'une fois le changement validé.
 */
final readonly class ReplacePartnerImageCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private PartnerRepositoryInterface $repository,
        private PartnerImageValidatorInterface $imageValidator,
        private PartnerImageStorageInterface $imageStorage,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(ReplacePartnerImageCommand $command): PartnerItem
    {
        $partnerId = PartnerId::fromString($command->partnerId);
        $editorId = null !== $command->editorId ? PartnerOwnerId::fromString($command->editorId) : null;
        $this->imageValidator->validate($command->imageFile);

        $imageName = $this->imageStorage->store($command->imageFile);

        try {
            $replacement = $this->transactional->transactional(function () use ($command, $partnerId, $editorId, $imageName): array {
                $partner = $this->repository->findByIdForUpdate($partnerId);

                if (!$partner instanceof Partner) {
                    throw new PartnerNotFoundException();
                }

                $partner->assertImageReplaceableBy($editorId, $command->isAdministrator);
                $previousImageName = $partner->getImageName();
                $partner->replaceImage($imageName, $this->clock->now());

                $this->repository->save($partner);
                $this->eventBus->publishAll($partner->releaseEvents());

                return ['previousImageName' => $previousImageName, 'partner' => $partner];
            });
        } catch (Exception $exception) {
            $this->imageStorage->remove($imageName);

            throw $exception;
        }

        if (null !== $replacement['previousImageName']) {
            $this->imageStorage->remove($replacement['previousImageName']);
        }

        return PartnerItem::fromPartner($replacement['partner']);
    }
}
