<?php

declare(strict_types=1);

namespace App\Domain\Gallery\Model;

use App\Domain\Gallery\Event\ImageDeletedEvent;
use App\Domain\Gallery\Event\ImageFileReplacedEvent;
use App\Domain\Gallery\Event\ImageMovedEvent;
use App\Domain\Gallery\Event\ImageUploadedEvent;
use App\Domain\Gallery\Event\ImageViewedEvent;
use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\ImageFile;
use App\Domain\Gallery\ValueObject\ImageId;
use App\Domain\SharedKernel\Event\DomainEventTrait;
use DateTimeImmutable;
use LogicException;

/**
 * Image de la galerie, rangée dans une catégorie.
 *
 * Elle n'existe jamais sans fichier : l'ancienne API la créait d'abord vide, puis lui attachait un
 * fichier par une seconde requête.
 *
 * Le nombre de vues n'est jamais modifié par cet agrégat : il enregistre la vue (`recordView()`),
 * et le repository incrémente le compteur par une requête atomique, comme les clics du portfolio
 * (`RecordImageViewCommandHandler`).
 */
final class Image
{
    use DomainEventTrait;

    private function __construct(
        private readonly ImageId $id,
        private CategoryId $categoryId,
        private ImageFile $file,
        private readonly int $viewCount,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
    }

    public static function upload(
        ImageId $id,
        CategoryId $categoryId,
        ImageFile $file,
        DateTimeImmutable $now,
    ): self {
        $image = new self(
            id: $id,
            categoryId: $categoryId,
            file: $file,
            viewCount: 0,
            createdAt: $now,
            updatedAt: $now,
        );

        $image->recordEvent(new ImageUploadedEvent($id, $now));

        return $image;
    }

    public static function reconstitute(
        ImageId $id,
        CategoryId $categoryId,
        ImageFile $file,
        int $viewCount,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
    ): self {
        self::assertViewCountNotNegative($viewCount);

        return new self(
            id: $id,
            categoryId: $categoryId,
            file: $file,
            viewCount: $viewCount,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );
    }

    /**
     * L'existence de la catégorie se vérifie avant : le cas d'usage la cherche dans l'arbre.
     */
    public function moveTo(CategoryId $categoryId, DateTimeImmutable $now): void
    {
        if ($categoryId->equals($this->categoryId)) {
            return;
        }

        $previousCategoryId = $this->categoryId;
        $this->categoryId = $categoryId;
        $this->touch($now);
        $this->recordEvent(new ImageMovedEvent($this->id, $previousCategoryId, $categoryId, $now));
    }

    /**
     * Le nom vient du stockage, qui en tire un nouveau à chaque dépôt : l'ancien fichier n'est
     * jamais réécrit, il est supprimé par le cas d'usage une fois le changement validé.
     */
    public function replaceFile(ImageFile $file, DateTimeImmutable $now): void
    {
        $this->file = $file;
        $this->touch($now);
        $this->recordEvent(new ImageFileReplacedEvent($this->id, $now));
    }

    /**
     * Un visiteur affiche l'image. Ni le compteur ni `updatedAt` ne changent ici : le compteur est
     * écrit par le repository, et une vue ne révise pas l'image.
     */
    public function recordView(DateTimeImmutable $now): void
    {
        $this->recordEvent(new ImageViewedEvent($this->id, $now));
    }

    public function delete(DateTimeImmutable $now): void
    {
        $this->recordEvent(new ImageDeletedEvent($this->id, $now));
    }

    public function getId(): ImageId
    {
        return $this->id;
    }

    public function getCategoryId(): CategoryId
    {
        return $this->categoryId;
    }

    public function getFile(): ImageFile
    {
        return $this->file;
    }

    public function getViewCount(): int
    {
        return $this->viewCount;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private static function assertViewCountNotNegative(int $viewCount): void
    {
        if ($viewCount < 0) {
            throw new LogicException(sprintf('An image cannot have %d views.', $viewCount));
        }
    }

    private function touch(DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }
}
