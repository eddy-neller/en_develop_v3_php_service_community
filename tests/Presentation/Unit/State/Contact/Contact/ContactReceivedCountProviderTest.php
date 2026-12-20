<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Contact\Contact;

use ApiPlatform\Metadata\Operation;
use App\Application\Contact\ReadModel\ContactCount;
use App\Application\Contact\UseCase\Query\DisplayReceivedContactCount\DisplayReceivedContactCountQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Contact\Presenter\ContactResourcePresenter;
use App\Presentation\Contact\State\Contact\ContactReceivedCountProvider;
use App\Tests\Presentation\Unit\State\Contact\ContactStateTestTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ContactReceivedCountProviderTest extends TestCase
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

    public function testProvideCountsForTheAuthenticatedMember(): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): ContactCount {
                $this->assertInstanceOf(DisplayReceivedContactCountQuery::class, $query);
                $this->assertSame(self::RECIPIENT_ID, $query->memberId);

                return new ContactCount(3);
            });

        $resource = new ContactReceivedCountProvider($this->queryBus, new ContactResourcePresenter(), $this->currentMember(self::RECIPIENT_ID))
            ->provide($this->operation);

        $this->assertSame(3, $resource->count);
    }
}
