<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Guestbook\Signature;

use ApiPlatform\Metadata\Operation;
use App\Application\Guestbook\ReadModel\SignatureList;
use App\Application\Guestbook\UseCase\Query\DisplayListSignature\DisplayListSignatureQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Guestbook\Presenter\SignatureResourcePresenter;
use App\Presentation\Guestbook\State\Signature\SignatureCollectionProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class SignatureCollectionProviderTest extends TestCase
{
    use SignatureItemFactoryTrait;

    private QueryBusInterface&MockObject $queryBus;

    private Operation&MockObject $operation;

    private SignatureCollectionProvider $provider;

    protected function setUp(): void
    {
        $this->queryBus = $this->createMock(QueryBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');

        $this->provider = new SignatureCollectionProvider($this->queryBus, new SignatureResourcePresenter());
    }

    public function testProvideDispatchesPaginationAndOrderAndExposesTotals(): void
    {
        $request = new Request();

        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): SignatureList {
                $this->assertInstanceOf(DisplayListSignatureQuery::class, $query);
                $this->assertSame('2', $query->page);
                $this->assertSame('5', $query->itemsPerPage);
                $this->assertSame(['createdAt' => 'ASC'], $query->orderBy);
                $this->assertSame('café', $query->search);

                return new SignatureList(items: [$this->createSignatureItem()], totalItems: 6, totalPages: 2);
            });

        $resources = $this->provider->provide($this->operation, [], [
            'filters' => ['page' => '2', 'itemsPerPage' => '5', 'order' => ['createdAt' => 'asc', 'auteur' => 'desc'], 'q' => 'café'],
            'request' => $request,
        ]);

        $this->assertCount(1, $resources);
        $this->assertSame('Eddy', $resources[0]->auteur);
        $this->assertSame(6, $request->attributes->get('_total_items'));
        $this->assertSame(2, $request->attributes->get('_total_pages'));
    }

    public function testProvideIgnoresFiltersThatAreNotAnArray(): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): SignatureList {
                $this->assertInstanceOf(DisplayListSignatureQuery::class, $query);
                $this->assertNull($query->page);
                $this->assertNull($query->itemsPerPage);
                $this->assertSame([], $query->orderBy);

                return new SignatureList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->assertSame([], $this->provider->provide($this->operation, [], ['filters' => 'invalid']));
    }

    public function testProvideIgnoresASearchThatIsNotAString(): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): SignatureList {
                $this->assertInstanceOf(DisplayListSignatureQuery::class, $query);
                $this->assertNull($query->search);

                return new SignatureList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->assertSame([], $this->provider->provide($this->operation, [], ['filters' => ['q' => ['café']]]));
    }
}
