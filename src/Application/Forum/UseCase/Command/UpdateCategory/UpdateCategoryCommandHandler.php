<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\UpdateCategory;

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
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;

/**
 * La disposition est réservée (`lockLayout()`) avant d'être lue : deux déplacements croisés (A sous
 * B, B sous A), lus chacun avant l'autre, passeraient tous deux le contrôle de profondeur ; le
 * second attend donc le premier, puis le voit.
 *
 * Le nom est unique parmi les sœurs : il se vérifie dans la fratrie d'arrivée, qu'il change ou que
 * ce soit la fratrie qui change.
 */
final readonly class UpdateCategoryCommandHandler implements CommandHandlerInterface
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

    public function handle(UpdateCategoryCommand $command): CategoryItem
    {
        $categoryId = CategoryId::fromString($command->categoryId);
        $name = null !== $command->name ? CategoryName::fromString($command->name) : null;
        $description = null !== $command->description ? CategoryDescription::fromString($command->description) : null;
        $parentId = null !== $command->parentId ? CategoryId::fromString($command->parentId) : null;
        $position = null !== $command->position ? CategoryPosition::fromInt($command->position) : null;

        return $this->transactional->transactional(function () use ($command, $categoryId, $name, $description, $parentId, $position): CategoryItem {
            $this->repository->lockLayout();
            $board = CategoryBoard::of($this->repository->findAll());
            $category = $board->category($categoryId->toString());
            $currentParentId = $category->getParentId()?->toString();
            $targetParentId = $command->changeParent ? $parentId?->toString() : $currentParentId;
            $now = $this->clock->now();

            if (null !== $targetParentId && !$board->has($targetParentId)) {
                throw new CategoryNotFoundException('The parent forum category does not exist.');
            }

            $slug = $name instanceof CategoryName ? $this->slugGenerator->generate($name->toString()) : $category->getSlug();
            $this->assertNameFree($category, $targetParentId, $name, $slug);

            if ($name instanceof CategoryName) {
                $category->rename($name, $slug, $now);
            }

            if ($command->changeDescription) {
                $category->describe($description, $now);
            }

            $this->place($board, $category, $targetParentId, $position, $now);

            $this->repository->save($category);
            $this->eventBus->publishAll($category->releaseEvents());

            return $this->board()->item($categoryId->toString());
        });
    }

    /**
     * Un nom inchangé dans la même fratrie n'a rien à vérifier.
     *
     * @throws CategoryNameAlreadyUsedException
     */
    private function assertNameFree(Category $category, ?string $targetParentId, ?CategoryName $name, Slug $slug): void
    {
        if (!$name instanceof CategoryName && $targetParentId === $category->getParentId()?->toString()) {
            return;
        }

        $parentId = null !== $targetParentId ? CategoryId::fromString($targetParentId) : null;

        if ($this->repository->isNameOrSlugTaken($parentId, $name ?? $category->getName(), $slug, $category->getId())) {
            throw new CategoryNameAlreadyUsedException();
        }
    }

    /**
     * Sous un nouveau parent, à la dernière place sauf rang demandé ; sous le même, au rang demandé.
     * Un rang au-delà de la fratrie devient la dernière place.
     */
    private function place(CategoryBoard $board, Category $category, ?string $targetParentId, ?CategoryPosition $position, DateTimeImmutable $now): void
    {
        if ($targetParentId !== $category->getParentId()?->toString()) {
            $last = count($board->siblingsUnder($targetParentId)) + 1;

            $category->moveUnder(
                null !== $targetParentId ? $board->category($targetParentId) : null,
                [] !== $board->childrenOf($category->getId()->toString()),
                ($position ?? CategoryPosition::fromInt($last))->atMost($last),
                $now,
            );

            return;
        }

        if ($position instanceof CategoryPosition) {
            $category->reposition($position->atMost(count($board->siblingsUnder($targetParentId))), $now);
        }
    }

    private function board(): CategoryBoard
    {
        $activity = $this->activity->categories();

        return CategoryBoard::of($this->repository->findAll(), $activity, $this->authors->findByIds(CategoryBoard::authorIdsOf($activity)));
    }
}
