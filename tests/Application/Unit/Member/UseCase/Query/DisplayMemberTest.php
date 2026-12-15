<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Member\UseCase\Query;

use App\Application\Member\Port\MemberRepositoryInterface;
use App\Application\Member\Port\MemberUserbarUrlResolverInterface;
use App\Application\Member\UseCase\Query\DisplayMember\DisplayMemberQuery;
use App\Application\Member\UseCase\Query\DisplayMember\DisplayMemberQueryHandler;
use App\Domain\Member\Exception\MemberNotFoundException;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\MemberProfile;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Domain\Member\ValueObject\MemberUsername;
use App\Domain\Member\ValueObject\UserAccountId;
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
        $this->assertSame('/uploads/images/community/userbar/bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.png', $item->userbarUrl);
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

        $this->assertSame([DisplayMemberQuery::cacheTagFor(self::ACCOUNT)], $query->cacheTags());
        $this->assertNotSame(DisplayMemberQuery::cacheTagFor(self::ACCOUNT), DisplayMemberQuery::cacheTagFor('650e8400-e29b-41d4-a716-446655440000'));
        $this->assertStringContainsString(self::ACCOUNT, $query->cacheKey());
    }

    private function handlerReturning(?Member $member): DisplayMemberQueryHandler
    {
        $repository = $this->createStub(MemberRepositoryInterface::class);
        $repository->method('findByUserAccountId')->willReturn($member);

        $urls = $this->createStub(MemberUserbarUrlResolverInterface::class);
        $urls->method('resolve')->willReturnCallback(static fn (?string $name): ?string => null === $name ? null : '/uploads/images/community/userbar/' . $name);

        return new DisplayMemberQueryHandler($repository, $urls);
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
