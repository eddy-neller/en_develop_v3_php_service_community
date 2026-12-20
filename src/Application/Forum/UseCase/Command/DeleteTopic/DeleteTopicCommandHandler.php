<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\DeleteTopic;

use App\Application\Forum\Port\TopicRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Domain\Forum\ValueObject\TopicId;

/**
 * Le sujet part avec tous ses messages. Le repository retire ses compteurs de la catégorie, et à
 * chaque auteur le nombre de ses messages dans ce sujet.
 */
final readonly class DeleteTopicCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private TopicRepositoryInterface $topics,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(DeleteTopicCommand $command): void
    {
        $topicId = TopicId::fromString($command->topicId);

        $this->transactional->transactional(function () use ($topicId): void {
            $topic = $this->topics->findById($topicId) ?? throw new TopicNotFoundException();

            $topic->delete($this->clock->now());

            $this->topics->delete($topic);
            $this->eventBus->publishAll($topic->releaseEvents());
        });
    }
}
