<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Query\DisplayImage;

use App\Application\Gallery\Port\ImageRepositoryInterface;
use App\Application\Gallery\ReadModel\ImageItem;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\Gallery\Exception\ImageNotFoundException;
use App\Domain\Gallery\Model\Image;
use App\Domain\Gallery\ValueObject\ImageId;

final readonly class DisplayImageQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private ImageRepositoryInterface $images,
    ) {
    }

    public function handle(DisplayImageQuery $query): ImageItem
    {
        $image = $this->images->findById(ImageId::fromString($query->imageId));

        if (!$image instanceof Image) {
            throw new ImageNotFoundException();
        }

        return ImageItem::fromImage($image);
    }
}
