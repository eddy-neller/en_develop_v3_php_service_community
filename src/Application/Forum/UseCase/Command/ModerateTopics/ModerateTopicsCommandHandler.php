<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\ModerateTopics;

use App\Application\Forum\Port\ForumActivityReaderInterface;
use App\Application\Forum\Port\ForumAuthorDirectoryInterface;
use App\Application\Forum\Port\TopicRepositoryInterface;
use App\Application\Forum\ReadModel\ForumAuthorIds;
use App\Application\Forum\ReadModel\ModeratedTopics;
use App\Application\Forum\ReadModel\TopicItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Domain\Forum\Model\Topic;
use App\Domain\Forum\ValueObject\TopicId;
use App\Domain\Forum\ValueObject\TopicModeration;

/**
 * Ouvrir, fermer, épingler ou désépingler plusieurs sujets d'un coup. Tout ou rien : un seul sujet
 * inconnu, et aucun ne change (404). Un sujet déjà dans l'état demandé compte, sans fait publié.
 *
 * Les sujets sont lus verrouillés : déplacé entre la lecture et la sauvegarde, un sujet paraîtrait
 * revenir dans sa catégorie de départ, et les compteurs des deux catégories seraient faussés.
 *
 * L'action est validée à l'entrée de l'API ; une valeur hors de `TopicModeration` n'arrive ici que
 * par une erreur de programmation.
 */
final readonly class ModerateTopicsCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private TopicRepositoryInterface $topics,
        private ForumActivityReaderInterface $activity,
        private ForumAuthorDirectoryInterface $authors,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(ModerateTopicsCommand $command): ModeratedTopics
    {
        $moderation = TopicModeration::from($command->action);
        // Les doublons se cherchent parmi les identifiants, pas parmi les textes reçus : la casse n'y compte pas.
        $topicIds = array_values(array_unique(array_map(TopicId::fromString(...), $command->topicIds)));

        $topics = $this->transactional->transactional(function () use ($moderation, $topicIds): array {
            $locked = $this->topics->findByIdsForUpdate($topicIds);
            $topics = array_map(
                static fn (TopicId $id): Topic => $locked[$id->toString()] ?? throw new TopicNotFoundException(),
                $topicIds,
            );
            $now = $this->clock->now();

            foreach ($topics as $topic) {
                $topic->moderate($moderation, $now);
                $this->topics->save($topic);
                $this->eventBus->publishAll($topic->releaseEvents());
            }

            return $topics;
        });

        $lastPosts = $this->activity->lastPostsOfTopics($topicIds);
        $authors = $this->authors->findByIds(ForumAuthorIds::of([...$topics, ...$lastPosts]));

        return new ModeratedTopics(
            count: count($topics),
            topics: array_map(static fn (Topic $topic): TopicItem => TopicItem::fromTopic($topic, $authors, $lastPosts), $topics),
        );
    }
}
