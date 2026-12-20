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
 * Épinglés d'abord, puis du dernier message le plus récent au plus ancien. Dans une racine, ses
 * sujets et ceux de ses sous-catégories, comme Discourse : la racine se lit comme un tout.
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
        $result = $this->topics->list($this->categoryIds($query->categoryId), $query->pinned, $query->closed, $pagination->page, $pagination->itemsPerPage);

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
    private function categoryIds(?string $categoryId): ?array
    {
        if (null === $categoryId) {
            return null;
        }

        $id = CategoryId::fromString($categoryId)->toString();
        $board = CategoryBoard::of($this->categories->findAll());

        if (!$board->has($id)) {
            throw new CategoryNotFoundException();
        }

        return array_map(CategoryId::fromString(...), [$id, ...$board->childrenOf($id)]);
    }
}
