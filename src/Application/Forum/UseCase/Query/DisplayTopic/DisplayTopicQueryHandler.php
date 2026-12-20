<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Query\DisplayTopic;

use App\Application\Forum\Port\ForumActivityReaderInterface;
use App\Application\Forum\Port\ForumAuthorDirectoryInterface;
use App\Application\Forum\Port\PostRepositoryInterface;
use App\Application\Forum\Port\TopicRepositoryInterface;
use App\Application\Forum\ReadModel\ForumAuthorIds;
use App\Application\Forum\ReadModel\PostItem;
use App\Application\Forum\ReadModel\TopicItem;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Domain\Forum\ValueObject\TopicId;

/**
 * Le sujet avec son message initial ; les réponses se lisent page par page
 * (`DisplayListPostQuery`).
 */
final readonly class DisplayTopicQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private TopicRepositoryInterface $topics,
        private PostRepositoryInterface $posts,
        private ForumActivityReaderInterface $activity,
        private ForumAuthorDirectoryInterface $authors,
    ) {
    }

    public function handle(DisplayTopicQuery $query): TopicItem
    {
        $topic = $this->topics->findById(TopicId::fromString($query->topicId)) ?? throw new TopicNotFoundException();
        $initialPost = $this->posts->findById($topic->getInitialPostId());
        $lastPosts = $this->activity->lastPostsOfTopics([$topic->getId()]);
        $authors = $this->authors->findByIds(ForumAuthorIds::of([$topic, $initialPost, ...$lastPosts]));

        return TopicItem::fromTopic(
            $topic,
            $authors,
            $lastPosts,
            $initialPost instanceof \App\Domain\Forum\Model\Post ? PostItem::fromPost($initialPost, $authors) : null,
        );
    }
}
