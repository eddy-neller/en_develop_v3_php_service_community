<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Forum\Category;

use ApiPlatform\Metadata\Operation;
use App\Application\Forum\ReadModel\CategoryItem;
use App\Application\Forum\UseCase\Query\DisplayCategory\DisplayCategoryQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Forum\State\Category\CategoryGetProvider;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Forum\ForumStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class CategoryGetProviderTest extends TestCase
{
    use ForumStateTestTrait;

    private QueryBusInterface&MockObject $queryBus;

    private Operation&MockObject $operation;

    protected function setUp(): void
    {
        $this->queryBus = $this->createMock(QueryBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');
    }

    public function testProvideDispatchesTheCategory(): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): CategoryItem {
                $this->assertInstanceOf(DisplayCategoryQuery::class, $query);
                $this->assertSame(self::CATEGORY_ID, $query->categoryId);

                return $this->createCategoryItem();
            });

        $resource = new CategoryGetProvider($this->queryBus, $this->presenter())->provide($this->operation, ['id' => self::CATEGORY_ID]);

        $this->assertSame(self::CATEGORY_ID, $resource->id);
        $this->assertSame('Everything about games.', $resource->description);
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

        new CategoryGetProvider($this->queryBus, $this->presenter())->provide($this->operation, $uriVariables);
    }
}
