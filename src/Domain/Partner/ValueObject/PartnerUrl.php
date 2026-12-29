<?php

declare(strict_types=1);

namespace App\Domain\Partner\ValueObject;

use App\Domain\Partner\Exception\InvalidPartnerUrlException;
use App\Domain\SharedKernel\Url\AsciiUrl;

/**
 * Adresse du partenaire : absolue, en http ou https, sur un nom de domaine (pas une IP nue ni
 * `localhost`), accents acceptés, comme l'exigeait l'`Assert\Url(requireTld: true)` de l'API en_develop_v2.
 *
 * Bornes reprises de l'API en_develop_v2.
 */
final readonly class PartnerUrl
{
    public const int MIN_LENGTH = 10;

    public const int MAX_LENGTH = 100;

    private const string HOST_PATTERN = '/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/i';

    private function __construct(
        private string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        $normalized = trim($value);

        if ('' === $normalized) {
            throw InvalidPartnerUrlException::empty();
        }

        $length = mb_strlen($normalized);

        if ($length < self::MIN_LENGTH) {
            throw InvalidPartnerUrlException::tooShort(self::MIN_LENGTH);
        }

        if ($length > self::MAX_LENGTH) {
            throw InvalidPartnerUrlException::tooLong(self::MAX_LENGTH);
        }

        $ascii = AsciiUrl::of($normalized);

        if (false === filter_var($ascii, FILTER_VALIDATE_URL)) {
            throw InvalidPartnerUrlException::invalidFormat();
        }

        $scheme = parse_url($ascii, PHP_URL_SCHEME);
        $host = parse_url($ascii, PHP_URL_HOST);

        if (
            !in_array(is_string($scheme) ? strtolower($scheme) : null, ['http', 'https'], true)
            || !is_string($host)
            || 1 !== preg_match(self::HOST_PATTERN, $host)
        ) {
            throw InvalidPartnerUrlException::invalidFormat();
        }

        return new self($normalized);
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
