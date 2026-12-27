<?php

declare(strict_types=1);

namespace App\Domain\Jukebox\ValueObject;

use LogicException;

/**
 * Le fichier d'un morceau, tel que le stockage l'a reçu : son nom dans le bucket, sa durée et son
 * poids, lus dans le fichier lui-même au dépôt.
 *
 * Ces valeurs viennent toujours du code, jamais d'un appelant : une valeur absurde est une erreur
 * de programmation, pas une saisie à refuser. La durée est gardée en millisecondes ; « MM:SS » se
 * calcule à l'affichage.
 */
final readonly class SongFile
{
    private function __construct(
        private string $name,
        private int $msDuration,
        private int $weight,
    ) {
    }

    public static function of(string $name, int $msDuration, int $weight): self
    {
        self::assertHasName($name);
        self::assertMeasuresPositive($msDuration, $weight);

        return new self($name, $msDuration, $weight);
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * En millisecondes.
     */
    public function getMsDuration(): int
    {
        return $this->msDuration;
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
            && $this->msDuration === $other->msDuration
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
            throw new LogicException('A song file must have a name.');
        }
    }

    private static function assertMeasuresPositive(int $msDuration, int $weight): void
    {
        if ($msDuration < 1 || $weight < 1) {
            throw new LogicException(sprintf('A song file cannot last %d ms for %d bytes.', $msDuration, $weight));
        }
    }
}
