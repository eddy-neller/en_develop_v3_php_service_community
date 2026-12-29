<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\OpenTopic;

use App\Application\Forum\Port\CategoryRepositoryInterface;
use App\Application\Forum\Port\ForumActivityReaderInterface;
use App\Application\Forum\Port\ForumAuthorDirectoryInterface;
use App\Application\Forum\Port\PostRepositoryInterface;
use App\Application\Forum\Port\TopicRepositoryInterface;
use App\Application\Forum\ReadModel\PostItem;
use App\Application\Forum\ReadModel\TopicItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Forum\Exception\CategoryNotFoundException;
use App\Domain\Forum\Exception\DeletedAuthorException;
use App\Domain\Forum\Model\Category;
use App\Domain\Forum\Model\Post;
use App\Domain\Forum\Model\Topic;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\PostContent;
use App\Domain\Forum\ValueObject\TopicTitle;

/**
 * Un sujet naît avec son message initial, dans la même transaction. Racine ou sous-catégorie, toute
 * catégorie accueille des sujets. Les compteurs de la catégorie et de l'auteur sont corrigés par le
 * repository.
 *
 * L'existence du compte n'est pas vérifiée : il vit chez `service_identity`, et le membre qui vient
 * de s'inscrire peut écrire avant que son inscription soit arrivée ici par le bus. Un auteur supprimé,
 * lui, est refusé : son jeton survit quelques minutes à son compte.
 */
final readonly class OpenTopicCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private CategoryRepositoryInterface $categories,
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

    public function handle(OpenTopicCommand $command): TopicItem
    {
        $categoryId = CategoryId::fromString($command->categoryId);
        $authorId = AuthorId::fromString($command->authorId);
        $title = TopicTitle::fromString($command->title);
        $content = PostContent::fromString($command->content);
        $slug = $this->slugGenerator->generate($title->toString());

        [$topic, $initialPost] = $this->transactional->transactional(function () use ($categoryId, $authorId, $title, $content, $slug): array {
            if ($this->authors->isDeleted($authorId)) {
                throw DeletedAuthorException::create();
            }

            if (!$this->categories->findById($categoryId) instanceof Category) {
                throw new CategoryNotFoundException();
            }

            $now = $this->clock->now();
            $topicId = $this->topics->nextIdentity();
            $initialPost = Post::writeInitial($this->posts->nextIdentity(), $topicId, $authorId, $content, $now);
            $topic = Topic::open($topicId, $categoryId, $authorId, $title, $slug, $initialPost->getId(), $now);

            $this->topics->open($topic, $initialPost);
            $this->eventBus->publishAll([...$topic->releaseEvents(), ...$initialPost->releaseEvents()]);

            return [$this->topics->findById($topicId) ?? $topic, $initialPost];
        });

        $lastPosts = $this->activity->lastPostsOfTopics([$topic->getId()]);
        $authors = $this->authors->findByIds([$authorId]);

        return TopicItem::fromTopic($topic, $authors, $lastPosts, PostItem::fromPost($initialPost, $authors));
    }
}
