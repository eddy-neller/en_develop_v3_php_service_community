<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\DeleteCategory;

use App\Application\Forum\Port\CategoryRepositoryInterface;
use App\Application\Forum\ReadModel\CategoryBoard;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Forum\ValueObject\CategoryId;

/**
 * Seule une catégorie vide disparaît : ni sous-catégorie, ni sujet (409 sinon). Ses sœurs suivantes
 * remontent d'un rang.
 */
final readonly class DeleteCategoryCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private CategoryRepositoryInterface $repository,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(DeleteCategoryCommand $command): void
    {
        $categoryId = CategoryId::fromString($command->categoryId);

        $this->transactional->transactional(function () use ($categoryId): void {
            // Réservé avant la lecture : une sous-catégorie créée ou déplacée ici entre-temps attend.
            $this->repository->lockLayout();
            $board = CategoryBoard::of($this->repository->findAll());
            $category = $board->category($categoryId->toString());

            $category->delete([] !== $board->childrenOf($categoryId->toString()), $this->clock->now());

            $this->repository->delete($category);
            $this->eventBus->publishAll($category->releaseEvents());
        });
    }
}
