<?php

declare(strict_types=1);

namespace App\Domain\Jukebox\ValueObject;

use App\Domain\Jukebox\Exception\InvalidSongTitleException;

/**
 * Titre affiché d'un morceau (« City Hunter - Without You »).
 *
 * L'ancienne API n'en avait pas : elle affichait le nom du fichier déposé, extension comprise. Il
 * n'est pas unique, deux versions d'un même titre pouvant coexister. 255 caractères au plus, la
 * taille de l'ancienne colonne `songName`.
 */
final readonly class SongTitle
{
    public const int MIN_LENGTH = 2;

    public const int MAX_LENGTH = 255;

    private function __construct(
        private string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        $normalized = trim($value);

        if ('' === $normalized) {
            throw InvalidSongTitleException::empty();
        }

        $length = mb_strlen($normalized);

        if ($length < self::MIN_LENGTH) {
            throw InvalidSongTitleException::tooShort(self::MIN_LENGTH);
        }

        if ($length > self::MAX_LENGTH) {
            throw InvalidSongTitleException::tooLong(self::MAX_LENGTH);
        }

        return new self($normalized);
    }

    /**
     * Le nom du fichier envoyé, sans son extension : le seul titre qu'affichait l'ancienne API.
     */
    public static function fromFileName(string $fileName): self
    {
        return self::fromString(pathinfo($fileName, PATHINFO_FILENAME));
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
