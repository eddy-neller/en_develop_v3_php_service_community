<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Command\ForgetCommentAuthor;

use App\Application\News\Port\CommentRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\News\ValueObject\AuthorId;

/**
 * Réaction à la suppression d'un compte, déclenchée par un message du bus : ses commentaires restent, et le nombre de commentaires de chaque article ne change
 * pas, mais ils n'ont plus d'auteur.
 * Tous, ou aucun : une seule transaction.
 *
 * Rejouée, elle ne trouve plus rien à cet auteur et ne change rien.
 */
final readonly class ForgetCommentAuthorCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private CommentRepositoryInterface $repository,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(ForgetCommentAuthorCommand $command): void
    {
        $authorId = AuthorId::fromString($command->userAccountId);

        $this->transactional->transactional(function () use ($authorId): void {
            $now = $this->clock->now();

            foreach ($this->repository->findByAuthor($authorId) as $comment) {
                $comment->forgetAuthor($now);
                $this->repository->save($comment);
                $this->eventBus->publishAll($comment->releaseEvents());
            }
        });
    }
}
