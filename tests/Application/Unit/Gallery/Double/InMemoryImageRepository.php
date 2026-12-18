<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Gallery\Double;

use App\Application\Gallery\Port\ImageRepositoryInterface;
use App\Domain\Gallery\Model\Image;
use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\ImageId;
use App\Domain\Gallery\ValueObject\ImageOwnerId;

/**
 * Images en mémoire, pour les cas d'usage. Le filtre de branche et le tri appartiennent à la
 * persistance, testée contre PostgreSQL : ici, `list()` rend les arguments reçus pour qu'on les vérifie.
 */
final class InMemoryImageRepository implements ImageRepositoryInterface
{
    /** @var array<string, Image> */
    public array $images = [];

    /** @var array<string, mixed>|null */
    public ?array $lastListArguments = null;

    public string $nextId = '660e8400-e29b-41d4-a716-446655440999';

    public function nextIdentity(): ImageId
    {
        return ImageId::fromString($this->nextId);
    }

    public function list(?CategoryId $category, bool $includeSubcategories, array $orderBy, int $page, int $itemsPerPage): array
    {
        $this->lastListArguments = [
            'category' => $category?->toString(),
            'includeSubcategories' => $includeSubcategories,
            'orderBy' => $orderBy,
            'page' => $page,
            'itemsPerPage' => $itemsPerPage,
        ];

        return ['items' => array_values($this->images), 'totalItems' => count($this->images), 'totalPages' => 1];
    }

    public function add(Image $image): void
    {
        $this->images[$image->getId()->toString()] = $image;
    }

    public function save(Image $image): void
    {
        $this->images[$image->getId()->toString()] = $image;
    }

    public function delete(Image $image): void
    {
        unset($this->images[$image->getId()->toString()]);
    }

    public function findById(ImageId $id): ?Image
    {
        return $this->images[$id->toString()] ?? null;
    }

    public function findByOwner(ImageOwnerId $ownerId): array
    {
        return array_values(array_filter(
            $this->images,
            static fn (Image $image): bool => $image->getOwnerId()?->equals($ownerId) ?? false,
        ));
    }

    public function incrementViewCount(ImageId $id): bool
    {
        return isset($this->images[$id->toString()]);
    }
}
