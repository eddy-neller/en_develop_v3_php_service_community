<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\ReplyToTopic;

use App\Application\Forum\Port\ForumAuthorDirectoryInterface;
use App\Application\Forum\Port\PostRepositoryInterface;
use App\Application\Forum\Port\TopicRepositoryInterface;
use App\Application\Forum\ReadModel\PostItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Forum\Exception\DeletedAuthorException;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Domain\Forum\Model\Post;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\PostContent;
use App\Domain\Forum\ValueObject\TopicId;

/**
 * Une réponse ne s'écrit que dans un sujet ouvert, pour tout le monde, modérateurs compris
 * (`Topic::assertOpenForReplies()`, 409).
 *
 * Le sujet est lu verrouillé (`findByIdForUpdate()`) : une fermeture en cours attend cette réponse,
 * ou cette réponse attend la fermeture et la voit. Lu sans verrou, il pourrait être fermé entre la
 * lecture et l'écriture, et recevoir une réponse fermé. Les compteurs sont corrigés par le
 * repository.
 *
 * Un auteur supprimé est refusé : son jeton survit quelques minutes à son compte.
 */
final readonly class ReplyToTopicCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private TopicRepositoryInterface $topics,
        private PostRepositoryInterface $posts,
        private ForumAuthorDirectoryInterface $authors,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(ReplyToTopicCommand $command): PostItem
    {
        $topicId = TopicId::fromString($command->topicId);
        $authorId = AuthorId::fromString($command->authorId);
        $content = PostContent::fromString($command->content);

        $reply = $this->transactional->transactional(function () use ($topicId, $authorId, $content): Post {
            if ($this->authors->isDeleted($authorId)) {
                throw DeletedAuthorException::create();
            }

            $topic = $this->topics->findByIdForUpdate($topicId) ?? throw new TopicNotFoundException();

            $topic->assertOpenForReplies();

            $reply = Post::reply($this->posts->nextIdentity(), $topicId, $authorId, $content, $this->clock->now());

            $this->posts->add($reply);
            $this->eventBus->publishAll($reply->releaseEvents());

            return $reply;
        });

        return PostItem::fromPost($reply, $this->authors->findByIds([$authorId]));
    }
}
