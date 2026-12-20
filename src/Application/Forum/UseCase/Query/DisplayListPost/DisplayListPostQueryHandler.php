<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Query\DisplayListPost;

use App\Application\Forum\Port\ForumAuthorDirectoryInterface;
use App\Application\Forum\Port\PostRepositoryInterface;
use App\Application\Forum\Port\TopicRepositoryInterface;
use App\Application\Forum\ReadModel\ForumAuthorIds;
use App\Application\Forum\ReadModel\PostItem;
use App\Application\Forum\ReadModel\PostList;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Application\Shared\ReadModel\Pagination;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Domain\Forum\Model\Post;
use App\Domain\Forum\Model\Topic;
use App\Domain\Forum\ValueObject\TopicId;

/**
 * Les messages d'un sujet, message initial d'abord, puis du plus ancien au plus récent. Sous un
 * sujet inconnu, il n'y a rien à lire : 404, comme pour le sujet.
 */
final readonly class DisplayListPostQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private TopicRepositoryInterface $topics,
        private PostRepositoryInterface $posts,
        private ForumAuthorDirectoryInterface $authors,
    ) {
    }

    public function handle(DisplayListPostQuery $query): PostList
    {
        $topicId = TopicId::fromString($query->topicId);
        $pagination = Pagination::fromRaw($query->page, $query->itemsPerPage);

        if (!$this->topics->findById($topicId) instanceof Topic) {
            throw new TopicNotFoundException();
        }

        $result = $this->posts->listByTopic($topicId, $pagination->page, $pagination->itemsPerPage);
        $authors = $this->authors->findByIds(ForumAuthorIds::of($result['items']));

        return new PostList(
            items: array_map(static fn (Post $post): PostItem => PostItem::fromPost($post, $authors), $result['items']),
            totalItems: $result['totalItems'],
            totalPages: $result['totalPages'],
        );
    }
}
