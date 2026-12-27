<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\ForgetForumAuthor;

use App\Application\Forum\Port\PostRepositoryInterface;
use App\Application\Forum\Port\TopicRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Forum\ValueObject\AuthorId;

/**
 * Réaction à la suppression d'un compte, déclenchée par un message du bus : ses sujets et ses
 * messages restent, les compteurs des sujets et des catégories ne changent pas, mais ils n'ont plus
 * d'auteur ; son nombre de messages disparaît avec lui. Tout, ou rien : une seule transaction.
 *
 * Les sujets sont lus verrouillés : déplacé entre la lecture et la sauvegarde, un sujet paraîtrait
 * revenir dans sa catégorie de départ, et les compteurs des deux catégories seraient faussés.
 *
 * Rejouée, elle ne trouve plus rien à cet auteur et ne change rien.
 */
final readonly class ForgetForumAuthorCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private TopicRepositoryInterface $topics,
        private PostRepositoryInterface $posts,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(ForgetForumAuthorCommand $command): void
    {
        $authorId = AuthorId::fromString($command->userAccountId);

        $this->transactional->transactional(function () use ($authorId): void {
            $now = $this->clock->now();

            foreach ($this->topics->findByAuthorForUpdate($authorId) as $topic) {
                $topic->forgetAuthor($now);
                $this->topics->save($topic);
                $this->eventBus->publishAll($topic->releaseEvents());
            }

            foreach ($this->posts->findByAuthor($authorId) as $post) {
                $post->forgetAuthor($now);
                $this->posts->save($post);
                $this->eventBus->publishAll($post->releaseEvents());
            }

            $this->posts->forgetAuthorStats($authorId);
        });
    }
}
