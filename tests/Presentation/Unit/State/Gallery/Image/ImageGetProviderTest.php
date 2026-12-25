<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Gallery\Image;

use App\Application\Gallery\UseCase\Query\DisplayImage\DisplayImageQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Gallery\State\Image\ImageGetProvider;
use App\Tests\Presentation\Unit\State\Gallery\GalleryStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ImageGetProviderTest extends TestCase
{
    use GalleryStateTestTrait;

    public function testProvideDescribesTheImage(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->once())->method('dispatch')
            ->with(new DisplayImageQuery(self::IMAGE_ID))
            ->willReturn($this->imageItem());

        $resource = new ImageGetProvider($queryBus, $this->presenter())->provide($this->operation(), ['id' => self::IMAGE_ID]);

        $this->assertSame('/uploads/images/community/gallery/abc.jpg', $resource->imageUrl);
        $this->assertSame([1280, 960, 204800, 7], [$resource->width, $resource->height, $resource->weight, $resource->nbView]);
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProvideRefusesAnInvalidId(array $uriVariables): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->never())->method('dispatch');

        $this->assertInvalidInput(fn () => new ImageGetProvider($queryBus, $this->presenter())->provide($this->operation(), $uriVariables));
    }
}
