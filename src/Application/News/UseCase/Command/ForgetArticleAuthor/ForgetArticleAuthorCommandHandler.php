<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Command\ForgetArticleAuthor;

use App\Application\News\Port\ArticleRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\News\ValueObject\AuthorId;

/**
 * Réaction à la suppression d'un compte, déclenchée par un message du bus : ses articles restent, publiés ou en attente, mais sans auteur.
 * Tous, ou aucun : une seule transaction.
 *
 * Rejouée, elle ne trouve plus rien à cet auteur et ne change rien.
 */
final readonly class ForgetArticleAuthorCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ArticleRepositoryInterface $repository,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(ForgetArticleAuthorCommand $command): void
    {
        $authorId = AuthorId::fromString($command->userAccountId);

        $this->transactional->transactional(function () use ($authorId): void {
            $now = $this->clock->now();

            foreach ($this->repository->findByAuthor($authorId) as $article) {
                $article->forgetAuthor($now);
                $this->repository->save($article);
                $this->eventBus->publishAll($article->releaseEvents());
            }
        });
    }
}
