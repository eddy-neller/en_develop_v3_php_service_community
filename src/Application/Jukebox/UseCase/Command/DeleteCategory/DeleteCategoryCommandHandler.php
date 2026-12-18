<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\DeleteCategory;

use App\Application\Jukebox\Port\CategoryRepositoryInterface;
use App\Application\Jukebox\ReadModel\CategoryCatalog;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Jukebox\Exception\CategoryNotFoundException;
use App\Domain\Jukebox\Model\Category;
use App\Domain\Jukebox\ValueObject\CategoryId;

/**
 * Seule une catégorie vide disparaît : ni sous-catégorie, ni morceau (409 sinon). L'ancienne API
 * supprimait toute la branche et laissait les fichiers dans le bucket ; ici, on vide d'abord.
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
            $this->repository->lockTree();
            $category = $this->repository->findById($categoryId);

            if (!$category instanceof Category) {
                throw new CategoryNotFoundException();
            }

            $category->delete(CategoryCatalog::of($this->repository->findAll())->tree(), $this->clock->now());
            $this->repository->delete($category);
            $this->eventBus->publishAll($category->releaseEvents());
        });
    }
}
