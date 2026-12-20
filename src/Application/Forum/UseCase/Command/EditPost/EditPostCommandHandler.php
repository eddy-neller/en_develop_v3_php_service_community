<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\EditPost;

use App\Application\Forum\Port\ForumAuthorDirectoryInterface;
use App\Application\Forum\Port\PostRepositoryInterface;
use App\Application\Forum\ReadModel\ForumAuthorIds;
use App\Application\Forum\ReadModel\PostItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Forum\Exception\PostNotFoundException;
use App\Domain\Forum\Model\Post;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\PostContent;
use App\Domain\Forum\ValueObject\PostId;

/**
 * Par son auteur ou un modérateur, sujet fermé compris : fermer n'arrête que les réponses.
 */
final readonly class EditPostCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private PostRepositoryInterface $posts,
        private ForumAuthorDirectoryInterface $authors,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(EditPostCommand $command): PostItem
    {
        $postId = PostId::fromString($command->postId);
        $editorId = null !== $command->editorId ? AuthorId::fromString($command->editorId) : null;
        $content = PostContent::fromString($command->content);

        $post = $this->transactional->transactional(function () use ($command, $postId, $editorId, $content): Post {
            $post = $this->posts->findById($postId) ?? throw new PostNotFoundException();

            $post->assertEditableBy($editorId, $command->isModerator);
            $post->edit($content, $this->clock->now());

            $this->posts->save($post);
            $this->eventBus->publishAll($post->releaseEvents());

            return $post;
        });

        return PostItem::fromPost($post, $this->authors->findByIds(ForumAuthorIds::of([$post])));
    }
}
