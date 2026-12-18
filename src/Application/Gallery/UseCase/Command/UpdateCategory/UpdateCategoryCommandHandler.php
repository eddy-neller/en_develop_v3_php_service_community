<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Command\UpdateCategory;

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
 * Déplacer une catégorie n'est sûr que sur un arbre que personne ne change en même temps : deux
 * déplacements croisés (A sous B, B sous A), lus chacun avant l'autre, passeraient tous deux le
 * contrôle de cycle. L'arbre est donc réservé (`lockTree()`) avant d'être lu, et le second
 * déplacement attend le premier, puis le voit.
 */
final readonly class UpdateCategoryCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private CategoryRepositoryInterface $repository,
        private SlugGeneratorInterface $slugGenerator,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(UpdateCategoryCommand $command): CategoryItem
    {
        $categoryId = CategoryId::fromString($command->categoryId);
        $title = null !== $command->title ? CategoryTitle::fromString($command->title) : null;
        $description = null !== $command->description ? CategoryDescription::fromString($command->description) : null;
        $parentId = null !== $command->parentId ? CategoryId::fromString($command->parentId) : null;

        return $this->transactional->transactional(function () use ($command, $categoryId, $title, $description, $parentId): CategoryItem {
            $this->repository->lockTree();
            $categories = $this->repository->findAll();
            $catalog = CategoryCatalog::of($categories);
            $category = $this->find($categories, $categoryId);
            $now = $this->clock->now();

            if ($title instanceof CategoryTitle) {
                $slug = $this->slugGenerator->generate($title->toString());

                if ($this->repository->isTitleOrSlugTaken($title, $slug, $categoryId)) {
                    throw new CategoryTitleAlreadyUsedException();
                }

                $category->retitle($title, $slug, $now);
            }

            if ($command->changeDescription) {
                $category->describe($description, $now);
            }

            if ($command->changeParent) {
                if ($parentId instanceof CategoryId && !$catalog->has($parentId->toString())) {
                    throw new CategoryNotFoundException('The parent category does not exist.');
                }

                $category->moveUnder($parentId, $catalog->tree(), $now);
            }

            $this->repository->save($category);
            $this->eventBus->publishAll($category->releaseEvents());

            // Relu après coup : le déplacement a changé l'arbre, donc le niveau et les totaux.
            return CategoryCatalog::of($categories)->item($categoryId->toString());
        });
    }

    /**
     * @param list<Category> $categories
     */
    private function find(array $categories, CategoryId $id): Category
    {
        foreach ($categories as $category) {
            if ($category->getId()->equals($id)) {
                return $category;
            }
        }

        throw new CategoryNotFoundException();
    }
}
