<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Command\CreateCategory;

use App\Application\Gallery\Port\CategoryRepositoryInterface;
use App\Application\Gallery\ReadModel\CategoryCatalog;
use App\Application\Gallery\ReadModel\CategoryItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Gallery\Exception\CategoryNotFoundException;
use App\Domain\Gallery\Exception\CategoryTitleAlreadyUsedException;
use App\Domain\Gallery\Model\Category;
use App\Domain\Gallery\ValueObject\CategoryDescription;
use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\CategoryTitle;

/**
 * L'arbre est réservé (`lockTree()`) avant d'être lu : un parent supprimé entre la lecture et
 * l'écriture ne peut plus l'être, la suppression attend ce commit. La clé étrangère arrêterait de
 * toute façon l'enfant d'un parent disparu, mais en 500 au lieu du 404 que voici.
 */
final readonly class CreateCategoryCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private CategoryRepositoryInterface $repository,
        private SlugGeneratorInterface $slugGenerator,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(CreateCategoryCommand $command): CategoryItem
    {
        // Toutes les entrées sont validées avant qu'un identifiant soit tiré.
        $title = CategoryTitle::fromString($command->title);
        $description = null !== $command->description ? CategoryDescription::fromString($command->description) : null;
        $parentId = null !== $command->parentId ? CategoryId::fromString($command->parentId) : null;
        $slug = $this->slugGenerator->generate($title->toString());

        return $this->transactional->transactional(function () use ($title, $description, $parentId, $slug): CategoryItem {
            $this->repository->lockTree();
            $categories = $this->repository->findAll();

            if ($parentId instanceof CategoryId && !CategoryCatalog::of($categories)->has($parentId->toString())) {
                throw new CategoryNotFoundException('The parent category does not exist.');
            }

            if ($this->repository->isTitleOrSlugTaken($title, $slug)) {
                throw new CategoryTitleAlreadyUsedException();
            }

            $category = Category::create(
                id: $this->repository->nextIdentity(),
                title: $title,
                slug: $slug,
                description: $description,
                parentId: $parentId,
                now: $this->clock->now(),
            );

            $this->repository->add($category);
            $this->eventBus->publishAll($category->releaseEvents());

            return CategoryCatalog::of([...$categories, $category])->item($category->getId()->toString());
        });
    }
}
