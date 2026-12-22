<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Member\UseCase\Query;

use App\Application\Member\Port\MemberRepositoryInterface;
use App\Application\Member\UseCase\Query\DisplayListMember\DisplayListMemberQuery;
use App\Application\Member\UseCase\Query\DisplayListMember\DisplayListMemberQueryHandler;
use App\Application\Member\UseCase\Query\DisplayMember\DisplayMemberQuery;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\MemberProfile;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Domain\Member\ValueObject\MemberUsername;
use App\Domain\Member\ValueObject\UserAccountId;
use App\Tests\Application\Unit\Member\Double\InMemoryMemberForumPostCountReader;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DisplayListMemberTest extends TestCase
{
    private const string ACCOUNT = '550e8400-e29b-41d4-a716-446655440000';

    public function testHandleListsTheMembersByUsernameByDefault(): void
    {
        $repository = $this->createMock(MemberRepositoryInterface::class);
        $repository->expects($this->once())->method('list')
            ->with(null, ['username' => 'ASC'], 1, 30, null)
            ->willReturn(['items' => [$this->member()], 'totalItems' => 1, 'totalPages' => 1]);

        $forumPostCounts = new InMemoryMemberForumPostCountReader([self::ACCOUNT => 5]);

        $list = new DisplayListMemberQueryHandler($repository, $forumPostCounts)->handle(new DisplayListMemberQuery());

        $this->assertCount(1, $list->items);
        $this->assertSame(self::ACCOUNT, $list->items[0]->userAccountId);
        $this->assertSame('venom', $list->items[0]->username);
        $this->assertSame('Paris', $list->items[0]->city);
        $this->assertSame(5, $list->items[0]->forumPostCount);
        $this->assertSame([[self::ACCOUNT]], $forumPostCounts->calls, 'Les compteurs de la page en une lecture.');
        $this->assertSame(1, $list->totalItems);
        $this->assertSame(1, $list->totalPages);
    }

    public function testHandlePassesTheSearchTheOrderAndThePage(): void
    {
        $repository = $this->createMock(MemberRepositoryInterface::class);
        $repository->expects($this->once())->method('list')
            ->with('ven', ['createdAt' => 'DESC'], 2, 10, null)
            ->willReturn(['items' => [], 'totalItems' => 11, 'totalPages' => 2]);

        $list = new DisplayListMemberQueryHandler($repository, new InMemoryMemberForumPostCountReader())->handle(new DisplayListMemberQuery(
            search: '  ven ',
            page: '2',
            itemsPerPage: '10',
            orderBy: ['createdAt' => 'DESC'],
        ));

        $this->assertSame([], $list->items);
        $this->assertSame(11, $list->totalItems);
    }

    public function testTheDirectoryLeavesOutTheMemberWhoReadsIt(): void
    {
        $repository = $this->createMock(MemberRepositoryInterface::class);
        $repository->expects($this->once())->method('list')
            ->with(null, ['username' => 'ASC'], 1, 30, UserAccountId::fromString(self::ACCOUNT))
            ->willReturn(['items' => [], 'totalItems' => 0, 'totalPages' => 0]);

        new DisplayListMemberQueryHandler($repository, new InMemoryMemberForumPostCountReader())
            ->handle(new DisplayListMemberQuery(excludedUserAccountId: self::ACCOUNT));
    }

    public static function provideBlankSearches(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => ['   '];
    }

    #[DataProvider('provideBlankSearches')]
    public function testABlankSearchDoesNotFilter(string $search): void
    {
        $repository = $this->createMock(MemberRepositoryInterface::class);
        $repository->expects($this->once())->method('list')
            ->with(null, ['username' => 'ASC'], 1, 30, null)
            ->willReturn(['items' => [], 'totalItems' => 0, 'totalPages' => 0]);

        new DisplayListMemberQueryHandler($repository, new InMemoryMemberForumPostCountReader())->handle(new DisplayListMemberQuery(search: $search));
    }

    public function testTheCacheKeyDependsOnEveryParameterButNotOnTheOrderOfTheSortFields(): void
    {
        $query = new DisplayListMemberQuery(search: 'ven', page: '1', itemsPerPage: '10', orderBy: ['username' => 'ASC', 'createdAt' => 'DESC']);

        $this->assertSame(
            $query->cacheKey(),
            new DisplayListMemberQuery(search: 'ven', page: '1', itemsPerPage: '10', orderBy: ['createdAt' => 'DESC', 'username' => 'ASC'])->cacheKey(),
        );
        $this->assertNotSame($query->cacheKey(), new DisplayListMemberQuery(search: 'nom', page: '1', itemsPerPage: '10')->cacheKey());
        $this->assertNotSame($query->cacheKey(), new DisplayListMemberQuery(search: 'ven', page: '2', itemsPerPage: '10', orderBy: ['username' => 'ASC', 'createdAt' => 'DESC'])->cacheKey());
        $this->assertNotSame(
            $query->cacheKey(),
            new DisplayListMemberQuery(search: 'ven', page: '1', itemsPerPage: '10', orderBy: ['username' => 'ASC', 'createdAt' => 'DESC'], excludedUserAccountId: self::ACCOUNT)->cacheKey(),
            "L'annuaire d'un membre n'est pas la liste de l'administrateur.",
        );
        $this->assertSame([DisplayListMemberQuery::CACHE_TAG, DisplayMemberQuery::FORUM_POST_COUNT_CACHE_TAG], $query->cacheTags());
        $this->assertSame(3600, $query->cacheTtl());
    }

    private function member(): Member
    {
        $at = new DateTimeImmutable('2026-12-01 10:00:00');

        return Member::reconstitute(
            UserAccountId::fromString(self::ACCOUNT),
            MemberUsername::fromString('venom'),
            $at,
            MemberStatus::Active,
            $at,
            $at,
            MemberProfile::fromArray(['city' => 'Paris']),
        );
    }
}
