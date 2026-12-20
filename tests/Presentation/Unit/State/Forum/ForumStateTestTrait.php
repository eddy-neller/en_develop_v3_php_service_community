<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Forum;

use App\Application\Forum\ReadModel\CategoryItem;
use App\Application\Forum\ReadModel\ForumAuthor;
use App\Application\Forum\ReadModel\LastPost;
use App\Application\Forum\ReadModel\PostItem;
use App\Application\Forum\ReadModel\TopicItem;
use App\Application\Member\Port\MemberUserbarUrlResolverInterface;
use App\Presentation\Forum\Presenter\ForumResourcePresenter;
use App\Presentation\Forum\Security\ForumReader;
use DateTimeImmutable;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\UserInterface;

trait ForumStateTestTrait
{
    private const string CATEGORY_ID = '770e8400-e29b-41d4-a716-446655440001';

    private const string CHILD_ID = '770e8400-e29b-41d4-a716-446655440002';

    private const string TOPIC_ID = '880e8400-e29b-41d4-a716-446655440001';

    private const string POST_ID = '990e8400-e29b-41d4-a716-446655440001';

    private const string AUTHOR_ID = '550e8400-e29b-41d4-a716-446655440011';

    private const string OTHER_ID = '550e8400-e29b-41d4-a716-446655440022';

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideInvalidUriVariables(): iterable
    {
        yield 'missing id' => [[]];
        yield 'empty id' => [['id' => '']];
        yield 'non string id' => [['id' => 123]];
    }

    private function author(string $userAccountId = self::AUTHOR_ID): ForumAuthor
    {
        return new ForumAuthor($userAccountId, 'member', 'Carpe diem', 'Member signature', 'bar.png', 12);
    }

    private function lastPost(?string $authorId = self::OTHER_ID): LastPost
    {
        return new LastPost(
            postId: self::POST_ID,
            topicId: self::TOPIC_ID,
            topicTitle: 'Welcome',
            authorId: $authorId,
            createdAt: new DateTimeImmutable('2026-01-02 10:00:00'),
            author: null === $authorId ? null : new ForumAuthor($authorId, 'other', null, null, null, 3),
        );
    }

    private function createCategoryItem(?LastPost $lastPost = null): CategoryItem
    {
        $child = new CategoryItem(
            id: self::CHILD_ID,
            parentId: self::CATEGORY_ID,
            name: 'PC',
            slug: 'pc',
            description: null,
            position: 1,
            topicCount: 1,
            postCount: 2,
            totalTopicCount: 1,
            totalPostCount: 2,
            lastPost: $lastPost,
            children: [],
            createdAt: new DateTimeImmutable('2026-01-01 09:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-01 09:00:00'),
        );

        return new CategoryItem(
            id: self::CATEGORY_ID,
            parentId: null,
            name: 'Games',
            slug: 'games',
            description: 'Everything about games.',
            position: 1,
            topicCount: 0,
            postCount: 0,
            totalTopicCount: 1,
            totalPostCount: 2,
            lastPost: $lastPost,
            children: [$child],
            createdAt: new DateTimeImmutable('2026-01-01 09:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-01 09:00:00'),
        );
    }

    private function createPostItem(?string $authorId = self::AUTHOR_ID, bool $initial = false): PostItem
    {
        return new PostItem(
            id: self::POST_ID,
            topicId: self::TOPIC_ID,
            authorId: $authorId,
            author: null === $authorId ? null : $this->author($authorId),
            content: 'Hello everyone!',
            initial: $initial,
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
    }

    private function createTopicItem(?string $authorId = self::AUTHOR_ID, bool $withInitialPost = false, ?LastPost $lastPost = null): TopicItem
    {
        return new TopicItem(
            id: self::TOPIC_ID,
            categoryId: self::CHILD_ID,
            authorId: $authorId,
            author: null === $authorId ? null : $this->author($authorId),
            title: 'Welcome',
            slug: 'welcome',
            pinned: false,
            closed: false,
            postCount: 2,
            viewCount: 5,
            lastPost: $lastPost,
            initialPost: $withInitialPost ? $this->createPostItem($authorId, true) : null,
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
    }

    /**
     * Sans argument, un visiteur anonyme. Un administrateur est aussi modérateur, comme dans la
     * hiérarchie des rôles.
     */
    private function reader(?string $userAccountId = null, bool $isModerator = false): ForumReader
    {
        $user = null;

        if (null !== $userAccountId) {
            $user = $this->createStub(UserInterface::class);
            $user->method('getUserIdentifier')->willReturn($userAccountId);
        }

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);
        $security->method('isGranted')->willReturnCallback(static fn (string $role): bool => 'ROLE_MODERATEUR' === $role && $isModerator);

        return new ForumReader($security);
    }

    private function presenter(): ForumResourcePresenter
    {
        $userbarUrlResolver = $this->createStub(MemberUserbarUrlResolverInterface::class);
        $userbarUrlResolver->method('resolve')->willReturnCallback(
            static fn (?string $name): ?string => null === $name ? null : '/uploads/images/community/userbar/' . $name,
        );

        return new ForumResourcePresenter($userbarUrlResolver);
    }
}
