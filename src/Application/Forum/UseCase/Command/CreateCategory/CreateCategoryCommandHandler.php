<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\CreateCategory;

use App\Application\Forum\Port\CategoryRepositoryInterface;
use App\Application\Forum\Port\ForumActivityReaderInterface;
use App\Application\Forum\Port\ForumAuthorDirectoryInterface;
use App\Application\Forum\ReadModel\CategoryBoard;
use App\Application\Forum\ReadModel\CategoryItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Forum\Exception\CategoryNameAlreadyUsedException;
use App\Domain\Forum\Exception\CategoryNotFoundException;
use App\Domain\Forum\Model\Category;
use App\Domain\Forum\ValueObject\CategoryDescription;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\CategoryName;
use App\Domain\Forum\ValueObject\CategoryPosition;

/**
 * La disposition est réservée (`lockLayout()`) avant d'être lue : un parent supprimé entre la
 * lecture et l'écriture ne peut plus l'être, et deux créations simultanées ne prennent pas le même
 * rang. Un rang au-delà de la dernière place devient la dernière place.
 */
final readonly class CreateCategoryCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private CategoryRepositoryInterface $repository,
        private ForumActivityReaderInterface $activity,
        private ForumAuthorDirectoryInterface $authors,
        private SlugGeneratorInterface $slugGenerator,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(CreateCategoryCommand $command): CategoryItem
    {
        // Toutes les entrées sont validées avant qu'un identifiant soit tiré.
        $name = CategoryName::fromString($command->name);
        $description = null !== $command->description ? CategoryDescription::fromString($command->description) : null;
        $parentId = null !== $command->parentId ? CategoryId::fromString($command->parentId) : null;
        $position = null !== $command->position ? CategoryPosition::fromInt($command->position) : null;
        $slug = $this->slugGenerator->generate($name->toString());

        return $this->transactional->transactional(function () use ($name, $description, $parentId, $position, $slug): CategoryItem {
            $this->repository->lockLayout();
            $board = CategoryBoard::of($this->repository->findAll());
            $parent = null;

            if ($parentId instanceof CategoryId) {
                if (!$board->has($parentId->toString())) {
                    throw new CategoryNotFoundException('The parent forum category does not exist.');
                }

                $parent = $board->category($parentId->toString());
            }

            if ($this->repository->isNameOrSlugTaken($parentId, $name, $slug)) {
                throw new CategoryNameAlreadyUsedException();
            }

            $last = count($board->siblingsUnder($parentId?->toString())) + 1;

            $category = Category::create(
                id: $this->repository->nextIdentity(),
                parent: $parent,
                name: $name,
                slug: $slug,
                description: $description,
                position: ($position ?? CategoryPosition::fromInt($last))->atMost($last),
                now: $this->clock->now(),
            );

            $this->repository->add($category);
            $this->eventBus->publishAll($category->releaseEvents());

            return $this->board()->item($category->getId()->toString());
        });
    }

    private function board(): CategoryBoard
    {
        $activity = $this->activity->categories();

        return CategoryBoard::of($this->repository->findAll(), $activity, $this->authors->findByIds(CategoryBoard::authorIdsOf($activity)));
    }
}
