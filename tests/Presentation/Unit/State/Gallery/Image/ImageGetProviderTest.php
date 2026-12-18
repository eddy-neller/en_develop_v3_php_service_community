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

    public function testProvideShowsTheAuthorToTheAdministratorOnly(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->exactly(2))->method('dispatch')
            ->with(new DisplayImageQuery(self::IMAGE_ID))
            ->willReturn($this->imageItem());

        $visitor = new ImageGetProvider($queryBus, $this->presenter())->provide($this->operation(), ['id' => self::IMAGE_ID]);
        $admin = new ImageGetProvider($queryBus, $this->presenter($this->reader(self::USER_ID, true)))->provide($this->operation(), ['id' => self::IMAGE_ID]);

        $this->assertSame('/uploads/images/community/gallery/abc.jpg', $visitor->imageUrl);
        $this->assertSame([1280, 960, 204800, 7], [$visitor->width, $visitor->height, $visitor->weight, $visitor->nbView]);
        $this->assertNull($visitor->userAccountId);
        $this->assertSame(self::USER_ID, $admin->userAccountId);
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
