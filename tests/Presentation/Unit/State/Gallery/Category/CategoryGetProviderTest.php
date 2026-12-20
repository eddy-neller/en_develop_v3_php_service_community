<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Gallery\Category;

use App\Application\Gallery\UseCase\Query\DisplayCategory\DisplayCategoryQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Gallery\State\Category\CategoryGetProvider;
use App\Tests\Presentation\Unit\State\Gallery\GalleryStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CategoryGetProviderTest extends TestCase
{
    use GalleryStateTestTrait;

    public function testProvidePresentsTheCategory(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->once())->method('dispatch')
            ->with(new DisplayCategoryQuery(self::CATEGORY_ID))
            ->willReturn($this->categoryItem());

        $resource = new CategoryGetProvider($queryBus, $this->presenter())->provide($this->operation(), ['id' => self::CATEGORY_ID]);

        $this->assertSame([1, 2, 5], [$resource->level, $resource->nbImage, $resource->nbImageTotal]);
        $this->assertSame([['id' => self::PARENT_ID, 'title' => 'Painting', 'slug' => 'painting']], $resource->ancestors);
        $this->assertSame([], $resource->children);
        $this->assertFalse($resource->hasChildren);
        $this->assertSame(0, $resource->nbChildren);
        $this->assertSame('Paintings made with oil.', $resource->description);
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProvideRefusesAnInvalidId(array $uriVariables): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->never())->method('dispatch');

        $this->assertInvalidInput(fn () => new CategoryGetProvider($queryBus, $this->presenter())->provide($this->operation(), $uriVariables));
    }
}
