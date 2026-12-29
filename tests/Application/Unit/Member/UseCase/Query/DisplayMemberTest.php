<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Member\UseCase\Query;

use App\Application\Member\Port\MemberRepositoryInterface;
use App\Application\Member\UseCase\Query\DisplayMember\DisplayMemberQuery;
use App\Application\Member\UseCase\Query\DisplayMember\DisplayMemberQueryHandler;
use App\Domain\Member\Exception\MemberNotFoundException;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\MemberProfile;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Domain\Member\ValueObject\MemberUsername;
use App\Domain\Member\ValueObject\UserAccountId;
use App\Tests\Application\Unit\Member\Double\InMemoryMemberForumPostCountReader;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class DisplayMemberTest extends TestCase
{
    private const string ACCOUNT = '550e8400-e29b-41d4-a716-446655440000';

    public function testHandleReturnsThePublicProfile(): void
    {
        $item = $this->handlerReturning($this->member(MemberStatus::Active))->handle(new DisplayMemberQuery(self::ACCOUNT));

        $this->assertSame(self::ACCOUNT, $item->userAccountId);
        $this->assertSame('venom', $item->username);
        $this->assertSame('Paris', $item->city);
        $this->assertSame('bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.png', $item->userbarName);
        $this->assertSame(12, $item->forumPostCount);
    }

    public function testAMemberWhoHasNotWrittenInTheForumHasNoPost(): void
    {
        $item = $this->handlerReturning($this->member(MemberStatus::Active), new InMemoryMemberForumPostCountReader())
            ->handle(new DisplayMemberQuery(self::ACCOUNT));

        $this->assertSame(0, $item->forumPostCount);
    }

    public function testHandleHidesADeletedMember(): void
    {
        $this->expectException(MemberNotFoundException::class);

        $this->handlerReturning($this->member(MemberStatus::Deleted))->handle(new DisplayMemberQuery(self::ACCOUNT));
    }

    public function testHandleReportsAMemberNotProvisionedYet(): void
    {
        $this->expectException(MemberNotFoundException::class);

        $this->handlerReturning(null)->handle(new DisplayMemberQuery(self::ACCOUNT));
    }

    public function testTheCacheIsTaggedPerMember(): void
    {
        $query = new DisplayMemberQuery(self::ACCOUNT);

        $this->assertSame([DisplayMemberQuery::cacheTagFor(self::ACCOUNT), DisplayMemberQuery::FORUM_POST_COUNT_CACHE_TAG], $query->cacheTags());
        $this->assertNotSame(DisplayMemberQuery::cacheTagFor(self::ACCOUNT), DisplayMemberQuery::cacheTagFor('650e8400-e29b-41d4-a716-446655440000'));
        $this->assertStringContainsString(self::ACCOUNT, $query->cacheKey());
    }

    /**
     * Le cache d'une fiche se purge par son identifiant : écrit autrement, il lui échapperait.
     */
    public function testTheCacheIgnoresTheCaseOfTheIdentifier(): void
    {
        $account = '1a2b3c4d-0001-4a00-8000-00000000000f';
        $query = new DisplayMemberQuery(strtoupper($account));

        $this->assertContains(DisplayMemberQuery::cacheTagFor($account), $query->cacheTags());
        $this->assertSame(new DisplayMemberQuery($account)->cacheKey(), $query->cacheKey());
    }

    private function handlerReturning(?Member $member, ?InMemoryMemberForumPostCountReader $forumPostCounts = null): DisplayMemberQueryHandler
    {
        $repository = $this->createStub(MemberRepositoryInterface::class);
        $repository->method('findByUserAccountId')->willReturn($member);

        return new DisplayMemberQueryHandler($repository, $forumPostCounts ?? new InMemoryMemberForumPostCountReader([self::ACCOUNT => 12]));
    }

    private function member(MemberStatus $status): Member
    {
        $at = new DateTimeImmutable('2026-12-01 10:00:00');

        return Member::reconstitute(
            UserAccountId::fromString(self::ACCOUNT),
            MemberUsername::fromString('venom'),
            $at,
            $status,
            $at,
            $at,
            MemberProfile::fromArray(['city' => 'Paris']),
            'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.png',
        );
    }
}
