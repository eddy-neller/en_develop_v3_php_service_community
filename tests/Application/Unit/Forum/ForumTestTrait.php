<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum;

use App\Application\Forum\ReadModel\CategoryActivity;
use App\Application\Forum\ReadModel\LastPost;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Forum\Model\Category;
use App\Domain\Forum\Model\Post;
use App\Domain\Forum\Model\Topic;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\CategoryDescription;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\CategoryName;
use App\Domain\Forum\ValueObject\CategoryPosition;
use App\Domain\Forum\ValueObject\PostContent;
use App\Domain\Forum\ValueObject\PostId;
use App\Domain\Forum\ValueObject\TopicId;
use App\Domain\Forum\ValueObject\TopicTitle;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Tests\Application\Unit\Forum\Double\InMemoryCategoryRepository;
use App\Tests\Application\Unit\Forum\Double\InMemoryForumActivityReader;
use App\Tests\Application\Unit\Forum\Double\InMemoryForumAuthorDirectory;
use App\Tests\Application\Unit\Forum\Double\InMemoryPostRepository;
use App\Tests\Application\Unit\Forum\Double\InMemoryTopicRepository;
use App\Tests\Application\Unit\Forum\Double\RecordingEventBus;
use DateTimeImmutable;

/**
 * Les doubles du forum, et un forum de départ : la racine « Jeux » (rang 1) avec ses
 * sous-catégories « PC » (1) et « Consoles » (2), puis la racine « Divers » (2). Le membre `MEMBER`
 * est connu de l'annuaire sous le pseudo « member », `OTHER_MEMBER` sous « other ».
 */
trait ForumTestTrait
{
    private InMemoryCategoryRepository $categories;

    private InMemoryTopicRepository $topics;

    private InMemoryPostRepository $posts;

    private InMemoryForumActivityReader $activity;

    private InMemoryForumAuthorDirectory $authors;

    private RecordingEventBus $eventBus;

    private function setUpForum(): void
    {
        $this->categories = new InMemoryCategoryRepository();
        $this->posts = new InMemoryPostRepository();
        $this->topics = new InMemoryTopicRepository($this->posts);
        $this->activity = new InMemoryForumActivityReader();
        $this->authors = new InMemoryForumAuthorDirectory();
        $this->eventBus = new RecordingEventBus();

        $this->authors->know(ForumIds::MEMBER, 'member');
        $this->authors->know(ForumIds::OTHER_MEMBER, 'other');

        $this->storeCategory(ForumIds::GAMES, 'Games', null, 1);
        $this->storeCategory(ForumIds::PC, 'PC', ForumIds::GAMES, 1);
        $this->storeCategory(ForumIds::CONSOLES, 'Consoles', ForumIds::GAMES, 2);
        $this->storeCategory(ForumIds::MISC, 'Misc', null, 2);
    }

    private function storeCategory(string $id, string $name, ?string $parentId, int $position, int $topicCount = 0, ?string $description = null): Category
    {
        $category = Category::reconstitute(
            id: CategoryId::fromString($id),
            parentId: null !== $parentId ? CategoryId::fromString($parentId) : null,
            name: CategoryName::fromString($name),
            slug: Slug::fromString(strtolower($name)),
            description: null === $description ? null : CategoryDescription::fromString($description),
            position: CategoryPosition::fromInt($position),
            topicCount: $topicCount,
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
        $this->categories->add($category);

        return $category;
    }

    /**
     * Un sujet et son message initial.
     */
    private function storeTopic(
        string $id = ForumIds::TOPIC,
        string $categoryId = ForumIds::PC,
        ?string $authorId = ForumIds::MEMBER,
        bool $closed = false,
        bool $pinned = false,
        string $initialPostId = ForumIds::INITIAL_POST,
    ): Topic {
        $topic = Topic::reconstitute(
            id: TopicId::fromString($id),
            categoryId: CategoryId::fromString($categoryId),
            authorId: null !== $authorId ? AuthorId::fromString($authorId) : null,
            title: TopicTitle::fromString('Welcome to the forum'),
            slug: Slug::fromString('welcome-to-the-forum'),
            initialPostId: PostId::fromString($initialPostId),
            pinned: $pinned,
            closed: $closed,
            postCount: 1,
            viewCount: 7,
            createdAt: new DateTimeImmutable('2026-01-02 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-02 10:00:00'),
        );
        $this->topics->save($topic);
        $this->storePost($initialPostId, $id, $authorId, true);

        return $topic;
    }

    private function storePost(string $id = ForumIds::REPLY, string $topicId = ForumIds::TOPIC, ?string $authorId = ForumIds::OTHER_MEMBER, bool $initial = false): Post
    {
        $post = Post::reconstitute(
            id: PostId::fromString($id),
            topicId: TopicId::fromString($topicId),
            authorId: null !== $authorId ? AuthorId::fromString($authorId) : null,
            content: PostContent::fromString($initial ? 'Hello everyone!' : 'Thanks for the welcome.'),
            initial: $initial,
            createdAt: new DateTimeImmutable('2026-01-03 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-03 10:00:00'),
        );
        $this->posts->add($post);

        return $post;
    }

    private function lastPost(string $postId, string $topicId, ?string $authorId, string $at): LastPost
    {
        return new LastPost($postId, $topicId, 'Welcome to the forum', $authorId, new DateTimeImmutable($at));
    }

    private function knowActivity(string $categoryId, int $postCount, ?LastPost $lastPost): void
    {
        $this->activity->categories[$categoryId] = new CategoryActivity($postCount, $lastPost);
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-02-01 10:00:00');
    }

    private function clock(): ClockInterface
    {
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn($this->now());

        return $clock;
    }

    private function transactional(): TransactionalInterface
    {
        $transactional = $this->createStub(TransactionalInterface::class);
        $transactional->method('transactional')->willReturnCallback(static fn (callable $operation): mixed => $operation());

        return $transactional;
    }

    private function slugGenerator(): SlugGeneratorInterface
    {
        $slugGenerator = $this->createStub(SlugGeneratorInterface::class);
        $slugGenerator->method('generate')->willReturnCallback(
            static fn (string $value): Slug => Slug::fromString(trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($value)), '-')),
        );

        return $slugGenerator;
    }
}
