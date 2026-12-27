<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\UpdateTopic;

use App\Application\Forum\Port\ForumActivityReaderInterface;
use App\Application\Forum\Port\ForumAuthorDirectoryInterface;
use App\Application\Forum\Port\PostRepositoryInterface;
use App\Application\Forum\Port\TopicRepositoryInterface;
use App\Application\Forum\ReadModel\ForumAuthorIds;
use App\Application\Forum\ReadModel\PostItem;
use App\Application\Forum\ReadModel\TopicItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Forum\Exception\PostNotFoundException;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Domain\Forum\Model\Post;
use App\Domain\Forum\Model\Topic;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\PostContent;
use App\Domain\Forum\ValueObject\TopicId;
use App\Domain\Forum\ValueObject\TopicTitle;

/**
 * Le titre et le message initial, par l'auteur du sujet ou un modérateur. Un sujet fermé se corrige
 * encore : fermer n'arrête que les réponses.
 *
 * Le sujet est lu verrouillé : déplacé entre la lecture et la sauvegarde, il paraîtrait revenir dans
 * sa catégorie de départ, et les compteurs des deux catégories seraient faussés.
 */
final readonly class UpdateTopicCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private TopicRepositoryInterface $topics,
        private PostRepositoryInterface $posts,
        private ForumActivityReaderInterface $activity,
        private ForumAuthorDirectoryInterface $authors,
        private SlugGeneratorInterface $slugGenerator,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(UpdateTopicCommand $command): TopicItem
    {
        $topicId = TopicId::fromString($command->topicId);
        $editorId = null !== $command->editorId ? AuthorId::fromString($command->editorId) : null;
        $title = null !== $command->title ? TopicTitle::fromString($command->title) : null;
        $content = null !== $command->content ? PostContent::fromString($command->content) : null;

        [$topic, $initialPost] = $this->transactional->transactional(function () use ($command, $topicId, $editorId, $title, $content): array {
            $topic = $this->topics->findByIdForUpdate($topicId) ?? throw new TopicNotFoundException();
            $initialPost = $this->posts->findById($topic->getInitialPostId()) ?? throw new PostNotFoundException();
            $now = $this->clock->now();

            $topic->assertEditableBy($editorId, $command->isModerator);

            if ($title instanceof TopicTitle) {
                $topic->retitle($title, $this->slugGenerator->generate($title->toString()), $now);
                $this->topics->save($topic);
            }

            if ($content instanceof PostContent) {
                $initialPost->edit($content, $now);
                $this->posts->save($initialPost);
            }

            $this->eventBus->publishAll([...$topic->releaseEvents(), ...$initialPost->releaseEvents()]);

            return [$topic, $initialPost];
        });

        return $this->item($topic, $initialPost);
    }

    private function item(Topic $topic, Post $initialPost): TopicItem
    {
        $lastPosts = $this->activity->lastPostsOfTopics([$topic->getId()]);
        $authors = $this->authors->findByIds(ForumAuthorIds::of([$topic, $initialPost, ...$lastPosts]));

        return TopicItem::fromTopic($topic, $authors, $lastPosts, PostItem::fromPost($initialPost, $authors));
    }
}
