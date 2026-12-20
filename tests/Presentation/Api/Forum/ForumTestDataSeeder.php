<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Forum;

use App\Application\Forum\Port\CategoryRepositoryInterface;
use App\Application\Forum\Port\PostRepositoryInterface;
use App\Application\Forum\Port\TopicRepositoryInterface;
use App\Application\Shared\Port\TransactionalInterface;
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
use App\Domain\Forum\ValueObject\TopicModeration;
use App\Domain\Forum\ValueObject\TopicTitle;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;

/**
 * Le forum de départ, écrit par les vrais repositories pour que compteurs et derniers messages
 * soient ceux qu'ils tiennent :
 *
 * - « Games » (rang 1), avec la sous-catégorie « PC » ; « Misc » (rang 2) ;
 * - dans « PC », « Welcome » de `user_member`, avec la réponse de `user_member_1` ;
 * - dans « Misc », « Old news » de `user_member_1`, fermé.
 *
 * `user_member` est connu de Member sous le pseudo « member », `user_member_1` n'y est pas encore.
 */
final readonly class ForumTestDataSeeder
{
    public const string GAMES_ID = '1a2b3c4d-0001-4000-8000-000000000001';

    public const string PC_ID = '1a2b3c4d-0001-4000-8000-000000000002';

    public const string MISC_ID = '1a2b3c4d-0001-4000-8000-000000000003';

    public const string WELCOME_ID = '1a2b3c4d-0002-4000-8000-000000000001';

    public const string CLOSED_ID = '1a2b3c4d-0002-4000-8000-000000000002';

    public const string WELCOME_POST_ID = '1a2b3c4d-0003-4000-8000-000000000001';

    public const string REPLY_ID = '1a2b3c4d-0003-4000-8000-000000000002';

    public const string CLOSED_POST_ID = '1a2b3c4d-0003-4000-8000-000000000003';

    public const string USERBAR = 'fedcba9876543210fedcba9876543210.png';

    public function __construct(
        private CategoryRepositoryInterface $categories,
        private TopicRepositoryInterface $topics,
        private PostRepositoryInterface $posts,
        private TransactionalInterface $transactional,
        private Connection $connection,
    ) {
    }

    /**
     * @param array<string, string> $userIds identifiant de compte de chaque utilisateur de test
     */
    public function seed(array $userIds): void
    {
        $this->transactional->transactional(function () use ($userIds): void {
            $games = $this->category(self::GAMES_ID, 'Games', null, 1);
            $this->category(self::PC_ID, 'PC', $games, 1);
            $this->category(self::MISC_ID, 'Misc', null, 2);

            $this->topic(self::WELCOME_ID, self::PC_ID, $userIds['user_member'], 'Welcome', self::WELCOME_POST_ID, 1);
            $this->posts->add(Post::reply(
                PostId::fromString(self::REPLY_ID),
                TopicId::fromString(self::WELCOME_ID),
                AuthorId::fromString($userIds['user_member_1']),
                PostContent::fromString('Thanks for the welcome.'),
                new DateTimeImmutable('2026-01-02 10:00:00'),
            ));

            $closed = $this->topic(self::CLOSED_ID, self::MISC_ID, $userIds['user_member_1'], 'Old news', self::CLOSED_POST_ID, 3);
            $closed->moderate(TopicModeration::Close, new DateTimeImmutable('2026-01-03 11:00:00'));

            $this->topics->save($closed);

            $this->connection->insert('member', [
                'user_account_id' => $userIds['user_member'],
                'username' => 'member',
                'username_as_of' => '2026-01-01 10:00:00',
                'status' => 'active',
                'profile' => json_encode(['quote' => 'Carpe diem', 'signature' => 'Member signature'], JSON_THROW_ON_ERROR),
                'userbar_name' => self::USERBAR,
                'created_at' => '2026-01-01 10:00:00',
                'updated_at' => '2026-01-01 10:00:00',
            ]);
        });
    }

    private function category(string $id, string $name, ?Category $parent, int $position): Category
    {
        $category = Category::create(
            id: CategoryId::fromString($id),
            parent: $parent,
            name: CategoryName::fromString($name),
            slug: Slug::fromString(strtolower($name)),
            description: null,
            position: CategoryPosition::fromInt($position),
            now: new DateTimeImmutable('2026-01-01 09:00:00'),
        );
        $this->categories->add($category);

        return $category;
    }

    private function topic(string $id, string $categoryId, string $authorId, string $title, string $postId, int $day): Topic
    {
        $now = new DateTimeImmutable(sprintf('2026-01-%02d 10:00:00', $day));
        $topic = Topic::open(
            TopicId::fromString($id),
            CategoryId::fromString($categoryId),
            AuthorId::fromString($authorId),
            TopicTitle::fromString($title),
            Slug::fromString(strtolower(str_replace(' ', '-', $title))),
            PostId::fromString($postId),
            $now,
        );

        $this->topics->open($topic, Post::writeInitial(
            PostId::fromString($postId),
            TopicId::fromString($id),
            AuthorId::fromString($authorId),
            PostContent::fromString('Hello everyone!'),
            $now,
        ));

        return $topic;
    }
}
