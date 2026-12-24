<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Query\DisplayListTopic;

use App\Application\Forum\Port\CategoryRepositoryInterface;
use App\Application\Forum\Port\ForumActivityReaderInterface;
use App\Application\Forum\Port\ForumAuthorDirectoryInterface;
use App\Application\Forum\Port\TopicRepositoryInterface;
use App\Application\Forum\ReadModel\CategoryBoard;
use App\Application\Forum\ReadModel\ForumAuthorIds;
use App\Application\Forum\ReadModel\TopicItem;
use App\Application\Forum\ReadModel\TopicList;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Application\Shared\ReadModel\Pagination;
use App\Domain\Forum\Exception\CategoryNotFoundException;
use App\Domain\Forum\Model\Topic;
use App\Domain\Forum\ValueObject\CategoryId;

/**
 * Épinglés d'abord, puis du dernier message le plus récent au plus ancien. Une catégorie donne les
 * sujets qui y sont rangés directement ; `includeSubcategories` y ajoute ceux de ses
 * sous-catégories, comme dans la galerie et le jukebox.
 */
final readonly class DisplayListTopicQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private CategoryRepositoryInterface $categories,
        private TopicRepositoryInterface $topics,
        private ForumActivityReaderInterface $activity,
        private ForumAuthorDirectoryInterface $authors,
    ) {
    }

    public function handle(DisplayListTopicQuery $query): TopicList
    {
        $pagination = Pagination::fromRaw($query->page, $query->itemsPerPage);
        $search = trim($query->search ?? '');

        $result = $this->topics->list(
            categoryIds: $this->categoryIds($query->categoryId, $query->includeSubcategories),
            pinned: $query->pinned,
            closed: $query->closed,
            search: '' !== $search ? $search : null,
            page: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );

        $lastPosts = $this->activity->lastPostsOfTopics(array_map(static fn (Topic $topic) => $topic->getId(), $result['items']));
        $authors = $this->authors->findByIds(ForumAuthorIds::of([...$result['items'], ...$lastPosts]));

        return new TopicList(
            items: array_map(static fn (Topic $topic): TopicItem => TopicItem::fromTopic($topic, $authors, $lastPosts), $result['items']),
            totalItems: $result['totalItems'],
            totalPages: $result['totalPages'],
        );
    }

    /**
     * @return list<CategoryId>|null
     *
     * @throws CategoryNotFoundException
     */
    private function categoryIds(?string $categoryId, bool $includeSubcategories): ?array
    {
        if (null === $categoryId) {
            return null;
        }

        $id = CategoryId::fromString($categoryId)->toString();
        $board = CategoryBoard::of($this->categories->findAll());

        if (!$board->has($id)) {
            throw new CategoryNotFoundException();
        }

        return array_map(CategoryId::fromString(...), $includeSubcategories ? [$id, ...$board->childrenOf($id)] : [$id]);
    }
}
