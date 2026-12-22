<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Member\Member;

use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Operation;
use App\Application\Member\Port\MemberUserbarUrlResolverInterface;
use App\Application\Member\ReadModel\MemberItem;
use App\Application\Member\ReadModel\MemberList;
use App\Application\Member\UseCase\Query\DisplayListMember\DisplayListMemberQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Member\ApiResource\MemberResource;
use App\Presentation\Member\Presenter\MemberResourcePresenter;
use App\Presentation\Member\State\Member\MemberCollectionProvider;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface;

final class MemberCollectionProviderTest extends TestCase
{
    private const string ACCOUNT = '550e8400-e29b-41d4-a716-446655440000';

    private const string READER = '660e8400-e29b-41d4-a716-446655440000';

    public function testProvideDispatchesSearchPaginationAndOrderAndExposesTotals(): void
    {
        $request = new Request();
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): MemberList {
                $this->assertInstanceOf(DisplayListMemberQuery::class, $query);
                $this->assertSame('ven', $query->search);
                $this->assertSame('2', $query->page);
                $this->assertSame('5', $query->itemsPerPage);
                // `city` n'est pas triable : il est écarté.
                $this->assertSame(['username' => 'DESC'], $query->orderBy);

                return new MemberList(items: [$this->item()], totalItems: 6, totalPages: 2);
            });

        $resources = $this->provider($queryBus)->provide($this->createStub(Operation::class), [], [
            'filters' => ['q' => 'ven', 'page' => '2', 'itemsPerPage' => '5', 'order' => ['username' => 'desc', 'city' => 'asc']],
            'request' => $request,
        ]);

        $this->assertCount(1, $resources);
        $this->assertSame(self::ACCOUNT, $resources[0]->userAccountId);
        $this->assertSame('venom', $resources[0]->username);
        $this->assertSame('/uploads/images/community/userbar/userbar.png', $resources[0]->userbarUrl);
        $this->assertSame(6, $request->attributes->get('_total_items'));
        $this->assertSame(2, $request->attributes->get('_total_pages'));
    }

    public function testTheListOfTheAdministratorExcludesNobody(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): MemberList {
                $this->assertInstanceOf(DisplayListMemberQuery::class, $query);
                $this->assertNull($query->excludedUserAccountId);

                return new MemberList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->provider($queryBus, self::READER)->provide(new GetCollection(name: MemberResource::PREFIX_NAME . 'col'), [], []);
    }

    public function testTheDirectoryExcludesTheBearerOfTheToken(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): MemberList {
                $this->assertInstanceOf(DisplayListMemberQuery::class, $query);
                $this->assertSame(self::READER, $query->excludedUserAccountId);

                return new MemberList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->provider($queryBus, self::READER)->provide(new GetCollection(name: MemberResource::OTHERS_OPERATION_NAME), [], []);
    }

    public function testTheDirectoryWithoutAnAuthenticatedUserIsDenied(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->never())->method('dispatch');

        $this->expectException(AccessDeniedException::class);

        $this->provider($queryBus)->provide(new GetCollection(name: MemberResource::OTHERS_OPERATION_NAME), [], []);
    }

    public function testProvideIgnoresASearchThatIsNotAString(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): MemberList {
                $this->assertInstanceOf(DisplayListMemberQuery::class, $query);
                $this->assertNull($query->search);

                return new MemberList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->assertSame([], $this->provider($queryBus)->provide($this->createStub(Operation::class), [], [
            'filters' => ['q' => ['ven']],
        ]));
    }

    public function testProvideIgnoresFiltersThatAreNotAnArray(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): MemberList {
                $this->assertInstanceOf(DisplayListMemberQuery::class, $query);
                $this->assertNull($query->search);
                $this->assertNull($query->page);
                $this->assertNull($query->itemsPerPage);
                $this->assertSame([], $query->orderBy);

                return new MemberList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->assertSame([], $this->provider($queryBus)->provide($this->createStub(Operation::class), [], ['filters' => 'invalid']));
    }

    private function provider(QueryBusInterface $queryBus, ?string $authenticated = null): MemberCollectionProvider
    {
        $user = null;
        if (null !== $authenticated) {
            $user = $this->createStub(UserInterface::class);
            $user->method('getUserIdentifier')->willReturn($authenticated);
        }

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);

        $resolver = $this->createStub(MemberUserbarUrlResolverInterface::class);
        $resolver->method('resolve')->willReturnCallback(
            static fn (?string $name): ?string => null === $name ? null : '/uploads/images/community/userbar/' . $name,
        );

        return new MemberCollectionProvider($queryBus, new MemberResourcePresenter($resolver), $security);
    }

    private function item(): MemberItem
    {
        $at = new DateTimeImmutable('2026-12-01 10:00:00');

        return new MemberItem(self::ACCOUNT, 'venom', 'Paris', null, null, null, null, null, 'userbar.png', 7, $at, $at);
    }
}
