<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Member\Member;

use ApiPlatform\Metadata\Operation;
use App\Application\Member\Port\MemberUserbarUrlResolverInterface;
use App\Application\Member\ReadModel\MemberItem;
use App\Application\Member\UseCase\Query\DisplayMember\DisplayMemberQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Member\Presenter\MemberResourcePresenter;
use App\Presentation\Member\State\Member\MemberGetProvider;
use App\Presentation\Shared\State\PresentationErrorCode;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Le membre visé vient de l'URL, ou du `sub` du jeton sur `/members/me` (`TargetMemberTrait`).
 */
final class MemberGetProviderTest extends TestCase
{
    private const string ACCOUNT = '550e8400-e29b-41d4-a716-446655440000';

    private const string TOKEN_SUBJECT = '650e8400-e29b-41d4-a716-446655440000';

    public function testGetTargetsTheMemberOfTheUrl(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->once())->method('dispatch')
            ->with($this->callback(static fn (DisplayMemberQuery $query): bool => self::ACCOUNT === $query->userAccountId))
            ->willReturn($this->item(self::ACCOUNT));

        $resource = new MemberGetProvider($queryBus, $this->presenter(), $this->security(null))
            ->provide($this->createStub(Operation::class), ['userAccountId' => self::ACCOUNT]);

        $this->assertSame(self::ACCOUNT, $resource->userAccountId);
        $this->assertSame('venom', $resource->username);
        $this->assertSame(7, $resource->nbForumPost);
    }

    public function testGetMeTargetsTheSubjectOfTheToken(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->once())->method('dispatch')
            ->with($this->callback(static fn (DisplayMemberQuery $query): bool => self::TOKEN_SUBJECT === $query->userAccountId))
            ->willReturn($this->item(self::TOKEN_SUBJECT));

        new MemberGetProvider($queryBus, $this->presenter(), $this->security(self::TOKEN_SUBJECT))
            ->provide($this->createStub(Operation::class));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideInvalidUserAccountId(): iterable
    {
        yield 'empty' => [''];
        yield 'not a string' => [42];
    }

    #[DataProvider('provideInvalidUserAccountId')]
    public function testAnInvalidUserAccountIdInTheUrlIsRejected(mixed $userAccountId): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        new MemberGetProvider($queryBus, $this->presenter(), $this->security(null))
            ->provide($this->createStub(Operation::class), ['userAccountId' => $userAccountId]);
    }

    public function testGetMeWithoutUserIsDenied(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->never())->method('dispatch');

        $this->expectException(AccessDeniedException::class);

        new MemberGetProvider($queryBus, $this->presenter(), $this->security(null))
            ->provide($this->createStub(Operation::class));
    }

    private function security(?string $subject): Security
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(null === $subject ? null : new InMemoryUser($subject, null));

        return $security;
    }

    private function item(string $userAccountId): MemberItem
    {
        $at = new DateTimeImmutable('2026-12-01 10:00:00');

        return new MemberItem($userAccountId, 'venom', 'Paris', null, null, null, null, null, null, 7, $at, $at);
    }

    private function presenter(): MemberResourcePresenter
    {
        $resolver = $this->createStub(MemberUserbarUrlResolverInterface::class);
        $resolver->method('resolve')->willReturnCallback(
            static fn (?string $name): ?string => null === $name ? null : '/uploads/images/community/userbar/' . $name,
        );

        return new MemberResourcePresenter($resolver);
    }
}
