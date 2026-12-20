<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\RecordTopicView;

use App\Application\Forum\Port\TopicRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Domain\Forum\ValueObject\TopicId;

/**
 * Une vue de sujet par un visiteur.
 *
 * L'agrégat enregistre le fait (`Topic::recordView()`), publié dans l'outbox : il ne purge que le
 * cache des sujets (`forum-topics`), pas celui des catégories, qui n'affichent aucune vue. Le
 * compteur, lui, est écrit par un `UPDATE … + 1` et non par `save()` : deux vues simultanées en
 * comptent bien deux. Si cette requête ne touche aucune ligne, le sujet a été supprimé entre la
 * lecture et l'écriture : la transaction s'annule, et le fait avec elle.
 *
 * Le quota Kong par IP de la route en borne le nombre.
 */
final readonly class RecordTopicViewCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private TopicRepositoryInterface $topics,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(RecordTopicViewCommand $command): void
    {
        $topicId = TopicId::fromString($command->topicId);

        $this->transactional->transactional(function () use ($topicId): void {
            $topic = $this->topics->findById($topicId) ?? throw new TopicNotFoundException();

            $topic->recordView($this->clock->now());

            if (!$this->topics->incrementViewCount($topicId)) {
                throw new TopicNotFoundException();
            }

            $this->eventBus->publishAll($topic->releaseEvents());
        });
    }
}
