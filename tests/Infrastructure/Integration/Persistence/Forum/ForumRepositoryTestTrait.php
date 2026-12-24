<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Forum;

use App\Domain\Forum\Model\Category;
use App\Domain\Forum\Model\Post;
use App\Domain\Forum\Model\Topic;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\CategoryName;
use App\Domain\Forum\ValueObject\CategoryPosition;
use App\Domain\Forum\ValueObject\PostContent;
use App\Domain\Forum\ValueObject\PostId;
use App\Domain\Forum\ValueObject\TopicId;
use App\Domain\Forum\ValueObject\TopicTitle;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Infrastructure\Adapter\Uuid\RamseyUuidGenerator;
use App\Infrastructure\Persistence\Doctrine\Forum\CategoryMapper;
use App\Infrastructure\Persistence\Doctrine\Forum\DoctrineCategoryRepository;
use App\Infrastructure\Persistence\Doctrine\Forum\DoctrinePostRepository;
use App\Infrastructure\Persistence\Doctrine\Forum\DoctrineTopicRepository;
use App\Infrastructure\Persistence\Doctrine\Forum\ForumCounters;
use App\Infrastructure\Persistence\Doctrine\Forum\PostMapper;
use App\Infrastructure\Persistence\Doctrine\Forum\TopicMapper;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Un forum de départ : deux racines, « Jeux » (avec ses sous-catégories « PC » et « Consoles ») et
 * « Divers ».
 */
trait ForumRepositoryTestTrait
{
    private const string GAMES = '11111111-1111-4111-8111-111111111111';

    private const string PC = '22222222-2222-4222-8222-222222222222';

    private const string CONSOLES = '33333333-3333-4333-8333-333333333333';

    private const string MISC = '44444444-4444-4444-8444-444444444444';

    private const string ALICE = '55555555-5555-4555-8555-555555555555';

    private const string BOB = '66666666-6666-4666-8666-666666666666';

    private EntityManagerInterface $em;

    private DoctrineCategoryRepository $categories;

    private DoctrineTopicRepository $topics;

    private DoctrinePostRepository $posts;

    private function bootRepositories(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $counters = new ForumCounters($em);
        $this->categories = new DoctrineCategoryRepository($em, new CategoryMapper($em), new RamseyUuidGenerator());
        $this->topics = new DoctrineTopicRepository($em, new TopicMapper($em), new PostMapper($em), $counters, new RamseyUuidGenerator());
        $this->posts = new DoctrinePostRepository($em, new PostMapper($em), $counters, new RamseyUuidGenerator());
    }

    private function seedCategories(): void
    {
        $games = $this->category(self::GAMES, 'Jeux', null, 1);
        $this->categories->add($games);
        $this->categories->add($this->category(self::PC, 'PC', $games, 1));
        $this->categories->add($this->category(self::CONSOLES, 'Consoles', $games, 2));
        $this->categories->add($this->category(self::MISC, 'Divers', null, 2));

        $this->em->clear();
    }

    private function category(string $id, string $name, ?Category $parent, int $position): Category
    {
        return Category::create(
            id: CategoryId::fromString($id),
            parent: $parent,
            name: CategoryName::fromString($name),
            slug: Slug::fromString(strtolower($name)),
            description: null,
            position: CategoryPosition::fromInt($position),
            now: new DateTimeImmutable('2026-12-20 10:00:00'),
        );
    }

    /**
     * Ouvre un sujet et rend son identifiant.
     */
    private function openTopic(string $categoryId, string $authorId = self::ALICE, string $at = '2026-12-20 10:00:00', string $title = 'Bienvenue sur le forum'): string
    {
        $topicId = $this->topics->nextIdentity();
        $postId = $this->posts->nextIdentity();
        $now = new DateTimeImmutable($at);

        $this->topics->open(
            Topic::open(
                id: $topicId,
                categoryId: CategoryId::fromString($categoryId),
                authorId: AuthorId::fromString($authorId),
                title: TopicTitle::fromString($title),
                slug: Slug::fromString('bienvenue-sur-le-forum'),
                initialPostId: $postId,
                now: $now,
            ),
            Post::writeInitial($postId, $topicId, AuthorId::fromString($authorId), PostContent::fromString('Bonjour à tous !'), $now),
        );

        return $topicId->toString();
    }

    /**
     * Répond à un sujet et rend l'identifiant de la réponse.
     */
    private function reply(string $topicId, string $authorId = self::BOB, string $at = '2026-12-20 11:00:00'): string
    {
        $postId = $this->posts->nextIdentity();

        $this->posts->add(Post::reply(
            id: $postId,
            topicId: TopicId::fromString($topicId),
            authorId: AuthorId::fromString($authorId),
            content: PostContent::fromString('Merci pour la réponse.'),
            now: new DateTimeImmutable($at),
        ));

        return $postId->toString();
    }

    private function loadTopic(string $topicId): Topic
    {
        $topic = $this->topics->findById(TopicId::fromString($topicId));
        self::assertInstanceOf(Topic::class, $topic);

        return $topic;
    }

    private function loadPost(string $postId): Post
    {
        $post = $this->posts->findById(PostId::fromString($postId));
        self::assertInstanceOf(Post::class, $post);

        return $post;
    }

    private function loadCategory(string $categoryId): Category
    {
        $category = $this->categories->findById(CategoryId::fromString($categoryId));
        self::assertInstanceOf(Category::class, $category);

        return $category;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $table, string $id): array
    {
        $row = $this->em->getConnection()->fetchAssociative(sprintf('SELECT * FROM %s WHERE id = :id', $table), ['id' => $id]);
        self::assertIsArray($row);

        return $row;
    }

    private function memberPostCount(string $userAccountId): ?int
    {
        $count = $this->em->getConnection()->fetchOne('SELECT post_count FROM forum_member_stats WHERE user_account_id = :id', ['id' => $userAccountId]);

        return false === $count ? null : (int) $count;
    }

    /**
     * L'invariant des compteurs stockés : ils valent toujours le vrai décompte, et chaque dernier
     * message est bien le plus récent.
     */
    private function assertCountersMatchTheContent(): void
    {
        $connection = $this->em->getConnection();

        self::assertSame([], $connection->fetchAllAssociative(
            'SELECT t.id FROM forum_topic t'
            . ' WHERE t.post_count <> (SELECT COUNT(*) FROM forum_post p WHERE p.topic_id = t.id)'
            . ' OR t.last_post_id IS DISTINCT FROM (SELECT p.id FROM forum_post p WHERE p.topic_id = t.id ORDER BY p.created_at DESC, p.id DESC LIMIT 1)',
        ), 'a topic counter or last post drifted');

        self::assertSame([], $connection->fetchAllAssociative(
            'SELECT c.id FROM forum_category c'
            . ' WHERE c.topic_count <> (SELECT COUNT(*) FROM forum_topic t WHERE t.category_id = c.id)'
            . ' OR c.post_count <> (SELECT COUNT(*) FROM forum_post p JOIN forum_topic t ON t.id = p.topic_id WHERE t.category_id = c.id)'
            . ' OR c.last_post_id IS DISTINCT FROM (SELECT p.id FROM forum_post p JOIN forum_topic t ON t.id = p.topic_id WHERE t.category_id = c.id ORDER BY p.created_at DESC, p.id DESC LIMIT 1)',
        ), 'a category counter or last post drifted');

        self::assertSame([], $connection->fetchAllAssociative(
            'SELECT s.user_account_id FROM forum_member_stats s'
            . ' WHERE s.post_count <> (SELECT COUNT(*) FROM forum_post p WHERE p.author_id = s.user_account_id)',
        ), 'a member post count drifted');
    }
}
