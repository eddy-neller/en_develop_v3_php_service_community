<?php

declare(strict_types=1);

namespace App\Domain\Gallery\ValueObject;

use LogicException;

/**
 * Le fichier d'une image, tel que le stockage l'a reçu : son nom dans le bucket, ses dimensions et
 * son poids, lus dans le fichier lui-même au dépôt (`GalleryImageValidatorInterface`).
 *
 * Ces valeurs viennent toujours du code, jamais d'un appelant : une valeur absurde est une erreur
 * de programmation, pas une saisie à refuser.
 */
final readonly class ImageFile
{
    private function __construct(
        private string $name,
        private int $width,
        private int $height,
        private int $weight,
    ) {
    }

    public static function of(string $name, int $width, int $height, int $weight): self
    {
        self::assertHasName($name);
        self::assertMeasuresPositive($width, $height, $weight);

        return new self($name, $width, $height, $weight);
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getWidth(): int
    {
        return $this->width;
    }

    public function getHeight(): int
    {
        return $this->height;
    }

    /**
     * En octets.
     */
    public function getWeight(): int
    {
        return $this->weight;
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name
            && $this->width === $other->width
            && $this->height === $other->height
            && $this->weight === $other->weight;
    }

    public function toString(): string
    {
        return $this->name;
    }

    public function __toString(): string
    {
        return $this->name;
    }

    private static function assertHasName(string $name): void
    {
        if ('' === $name) {
            throw new LogicException('An image file must have a name.');
        }
    }

    private static function assertMeasuresPositive(int $width, int $height, int $weight): void
    {
        if ($width < 1 || $height < 1 || $weight < 1) {
            throw new LogicException(sprintf('An image file cannot measure %dx%d pixels for %d bytes.', $width, $height, $weight));
        }
    }
}
