<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Contact\Contact;

use ApiPlatform\Metadata\Operation;
use App\Application\Contact\ReadModel\ContactItem;
use App\Application\Contact\UseCase\Query\DisplayContact\DisplayContactQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Contact\Presenter\ContactResourcePresenter;
use App\Presentation\Contact\State\Contact\ContactGetProvider;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Contact\ContactStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class ContactGetProviderTest extends TestCase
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

    public function testProvideDispatchesTheRequestAndItsViewerAndPresentsBothMembers(): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): ContactItem {
                $this->assertInstanceOf(DisplayContactQuery::class, $query);
                $this->assertSame(self::CONTACT_ID, $query->contactId);
                $this->assertSame(self::RECIPIENT_ID, $query->viewerId);

                return $this->createContactItem('accepted');
            });

        $resource = $this->provider(self::RECIPIENT_ID)->provide($this->operation, ['id' => self::CONTACT_ID]);

        $this->assertSame(self::CONTACT_ID, $resource->id);
        $this->assertSame('accepted', $resource->state);
        $this->assertSame(['userAccountId' => self::REQUESTER_ID, 'username' => 'alice'], $resource->requester);
        $this->assertSame(['userAccountId' => self::RECIPIENT_ID, 'username' => null], $resource->recipient);
        $this->assertSame('2026-01-01 10:00:00', $resource->createdAt->format('Y-m-d H:i:s'));
        $this->assertSame('2026-01-02 10:00:00', $resource->updatedAt->format('Y-m-d H:i:s'));
    }

    public static function provideInvalidUriVariables(): iterable
    {
        yield 'missing id' => [[]];
        yield 'empty id' => [['id' => '']];
        yield 'non string id' => [['id' => 123]];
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

    /**
     * La règle `security` de l'opération a déjà écarté l'anonyme ; s'il passait, le firewall
     * répondrait 401.
     */
    public function testProvideDeniesAnAnonymousCaller(): void
    {
        $this->queryBus->expects($this->never())->method('dispatch');

        $this->expectException(AccessDeniedException::class);

        $this->provider(null)->provide($this->operation, ['id' => self::CONTACT_ID]);
    }

    private function provider(?string $userAccountId = self::REQUESTER_ID): ContactGetProvider
    {
        return new ContactGetProvider($this->queryBus, new ContactResourcePresenter(), $this->currentMember($userAccountId));
    }
}
