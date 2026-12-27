<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\MoveTopic;

use App\Application\Forum\Port\CategoryRepositoryInterface;
use App\Application\Forum\Port\ForumActivityReaderInterface;
use App\Application\Forum\Port\ForumAuthorDirectoryInterface;
use App\Application\Forum\Port\TopicRepositoryInterface;
use App\Application\Forum\ReadModel\ForumAuthorIds;
use App\Application\Forum\ReadModel\TopicItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Forum\Exception\CategoryNotFoundException;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Domain\Forum\Model\Category;
use App\Domain\Forum\Model\Topic;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\TopicId;

/**
 * Le sujet emporte ses messages : le repository transfère ses compteurs d'une catégorie à l'autre,
 * et recalcule le dernier message des deux. Vers sa catégorie actuelle, rien ne change.
 *
 * Le sujet est lu verrouillé : sa catégorie actuelle est ainsi la vraie, même si un autre modérateur
 * le déplace au même moment.
 */
final readonly class MoveTopicCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private CategoryRepositoryInterface $categories,
        private TopicRepositoryInterface $topics,
        private ForumActivityReaderInterface $activity,
        private ForumAuthorDirectoryInterface $authors,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(MoveTopicCommand $command): TopicItem
    {
        $topicId = TopicId::fromString($command->topicId);
        $categoryId = CategoryId::fromString($command->categoryId);

        $topic = $this->transactional->transactional(function () use ($topicId, $categoryId): Topic {
            $topic = $this->topics->findByIdForUpdate($topicId) ?? throw new TopicNotFoundException();

            if (!$this->categories->findById($categoryId) instanceof Category) {
                throw new CategoryNotFoundException();
            }

            $topic->moveTo($categoryId, $this->clock->now());
            $this->topics->save($topic);
            $this->eventBus->publishAll($topic->releaseEvents());

            return $topic;
        });

        $lastPosts = $this->activity->lastPostsOfTopics([$topicId]);

        return TopicItem::fromTopic($topic, $this->authors->findByIds(ForumAuthorIds::of([$topic, ...$lastPosts])), $lastPosts);
    }
}
