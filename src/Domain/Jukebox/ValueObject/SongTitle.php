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

    private const string CONTROL_CHARACTER = '/[^\P{Cc}\t\n\r]/u';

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
     * Un titre lu dans un fichier, que personne n'a saisi : `null` s'il ne peut pas servir. Il n'est
     * pas passé par l'entrée de l'API, qui refuse les caractères de contrôle et les textes mal encodés.
     */
    public static function tryFrom(string $value): ?self
    {
        // `false` quand le texte n'est pas en UTF-8, 1 quand il porte un caractère de contrôle.
        if (0 !== preg_match(self::CONTROL_CHARACTER, $value)) {
            return null;
        }

        try {
            return self::fromString($value);
        } catch (InvalidSongTitleException) {
            return null;
        }
    }

    /**
     * Le nom du fichier envoyé, sans son extension : le seul titre qu'affichait l'ancienne API.
     */
    public static function fromFileName(string $fileName): self
    {
        return self::tryFrom(pathinfo($fileName, PATHINFO_FILENAME)) ?? throw InvalidSongTitleException::noneInFile();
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
