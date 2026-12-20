<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\DeletePost;

use App\Application\Forum\Port\PostRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Forum\Exception\PostNotFoundException;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\PostId;

/**
 * Par son auteur ou un modérateur, jamais le message initial (409) : c'est le sujet qu'on
 * supprime alors. Les compteurs et le dernier message sont corrigés par le repository.
 */
final readonly class DeletePostCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private PostRepositoryInterface $posts,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(DeletePostCommand $command): void
    {
        $postId = PostId::fromString($command->postId);
        $editorId = null !== $command->editorId ? AuthorId::fromString($command->editorId) : null;

        $this->transactional->transactional(function () use ($command, $postId, $editorId): void {
            $post = $this->posts->findById($postId) ?? throw new PostNotFoundException();

            $post->assertEditableBy($editorId, $command->isModerator);
            $post->delete($this->clock->now());

            $this->posts->delete($post);
            $this->eventBus->publishAll($post->releaseEvents());
        });
    }
}
