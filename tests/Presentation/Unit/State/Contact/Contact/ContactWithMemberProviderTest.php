<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Contact\Contact;

use ApiPlatform\Metadata\Operation;
use App\Application\Contact\ReadModel\ContactItem;
use App\Application\Contact\UseCase\Query\DisplayContactWithMember\DisplayContactWithMemberQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Contact\Presenter\ContactResourcePresenter;
use App\Presentation\Contact\State\Contact\ContactWithMemberProvider;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Contact\ContactStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class ContactWithMemberProviderTest extends TestCase
{
    use ContactStateTestTrait;

    private QueryBusInterface&MockObject $queryBus;

    private Operation&MockObject $operation;

    protected function setUp(): void
    {
        $this->queryBus = $this->createMock(QueryBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');
    }

    public function testProvideListsTheRequestBetweenBothMembers(): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): ContactItem {
                $this->assertInstanceOf(DisplayContactWithMemberQuery::class, $query);
                $this->assertSame(self::RECIPIENT_ID, $query->viewerId);
                $this->assertSame(self::REQUESTER_ID, $query->memberId);

                return $this->createContactItem('ignored');
            });

        $resources = $this->provider(self::RECIPIENT_ID)->provide($this->operation, ['userAccountId' => self::REQUESTER_ID]);

        $this->assertCount(1, $resources);
        $this->assertSame(self::CONTACT_ID, $resources[0]->id);
        $this->assertSame('ignored', $resources[0]->state);
    }

    public function testProvideIsEmptyWhenNothingLinksThem(): void
    {
        $this->queryBus->expects($this->once())->method('dispatch')->willReturn(null);

        $this->assertSame([], $this->provider()->provide($this->operation, ['userAccountId' => self::RECIPIENT_ID]));
    }

    public static function provideInvalidUriVariables(): iterable
    {
        yield 'missing id' => [[]];
        yield 'empty id' => [['userAccountId' => '']];
        yield 'non string id' => [['userAccountId' => 123]];
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProvideThrowsOnInvalidId(array $uriVariables): void
    {
        $this->queryBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->provider()->provide($this->operation, $uriVariables);
    }

    public function testProvideDeniesAnAnonymousCaller(): void
    {
        $this->queryBus->expects($this->never())->method('dispatch');

        $this->expectException(AccessDeniedException::class);

        $this->provider(null)->provide($this->operation, ['userAccountId' => self::RECIPIENT_ID]);
    }

    private function provider(?string $userAccountId = self::REQUESTER_ID): ContactWithMemberProvider
    {
        return new ContactWithMemberProvider($this->queryBus, new ContactResourcePresenter(), $this->currentMember($userAccountId));
    }
}
