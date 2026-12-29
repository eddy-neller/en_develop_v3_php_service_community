<?php

declare(strict_types=1);

namespace App\Domain\Member\ValueObject;

use App\Domain\Member\Exception\InvalidMemberProfileException;
use App\Domain\SharedKernel\Url\AsciiUrl;

/**
 * Ce qu'un membre dit de lui, repris du `ProfileInfo` de l'ancienne API, **sans la date de
 * naissance** (decision du 2026-12-14) : le profil est public, et une date de naissance n'a rien a
 * y faire.
 *
 * Chaque champ est facultatif. Une chaine vide ou faite d'espaces vaut « pas renseigne » : c'est
 * ainsi qu'on efface un champ. Les bornes sont celles de l'ancienne API.
 */
final readonly class MemberProfile
{
    /** @var array<string, array{int, int}> */
    public const array LENGTHS = [
        'city' => [2, 30],
        'hobbies' => [2, 200],
        'job' => [2, 80],
        'quote' => [2, 60],
        'signature' => [2, 150],
        'website' => [2, 100],
    ];

    private function __construct(
        private ?string $city,
        private ?string $hobbies,
        private ?string $job,
        private ?string $quote,
        private ?string $signature,
        private ?string $website,
    ) {
    }

    public static function empty(): self
    {
        return new self(null, null, null, null, null, null);
    }

    /**
     * @param array<string, mixed> $values les cles de `LENGTHS` ; une cle absente vaut `null`
     */
    public static function fromArray(array $values): self
    {
        $website = self::normalize('website', $values['website'] ?? null);
        self::assertWebsiteIsAWebUrl($website);

        return new self(
            self::normalize('city', $values['city'] ?? null),
            self::normalize('hobbies', $values['hobbies'] ?? null),
            self::normalize('job', $values['job'] ?? null),
            self::normalize('quote', $values['quote'] ?? null),
            self::normalize('signature', $values['signature'] ?? null),
            $website,
        );
    }

    /**
     * Les champs donnes remplacent les actuels, les autres restent : c'est la semantique d'un
     * PATCH. Une chaine vide efface.
     *
     * @param array<string, string|null> $changes `null` = inchange
     */
    public function with(array $changes): self
    {
        $values = $this->toArray();
        foreach ($changes as $field => $value) {
            if (null !== $value && array_key_exists($field, self::LENGTHS)) {
                $values[$field] = $value;
            }
        }

        return self::fromArray($values);
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function getHobbies(): ?string
    {
        return $this->hobbies;
    }

    public function getJob(): ?string
    {
        return $this->job;
    }

    public function getQuote(): ?string
    {
        return $this->quote;
    }

    public function getSignature(): ?string
    {
        return $this->signature;
    }

    public function getWebsite(): ?string
    {
        return $this->website;
    }

    public function equals(self $other): bool
    {
        return $this->toArray() === $other->toArray();
    }

    /**
     * @return array{city: ?string, hobbies: ?string, job: ?string, quote: ?string, signature: ?string, website: ?string}
     */
    public function toArray(): array
    {
        return [
            'city' => $this->city,
            'hobbies' => $this->hobbies,
            'job' => $this->job,
            'quote' => $this->quote,
            'signature' => $this->signature,
            'website' => $this->website,
        ];
    }

    private static function normalize(string $field, mixed $value): ?string
    {
        if (null === $value) {
            return null;
        }

        $normalized = trim(is_scalar($value) ? (string) $value : '');
        if ('' === $normalized) {
            return null;
        }

        self::assertLengthInRange($field, $normalized);

        return $normalized;
    }

    private static function isWebUrl(string $value): bool
    {
        $ascii = AsciiUrl::of($value);
        $scheme = parse_url($ascii, PHP_URL_SCHEME);
        $host = parse_url($ascii, PHP_URL_HOST);

        return false !== filter_var($ascii, FILTER_VALIDATE_URL)
            && in_array(is_string($scheme) ? strtolower($scheme) : null, ['http', 'https'], true)
            && is_string($host) && str_contains($host, '.');
    }

    private static function assertWebsiteIsAWebUrl(?string $website): void
    {
        if (null !== $website && !self::isWebUrl($website)) {
            throw InvalidMemberProfileException::invalidWebsite();
        }
    }

    private static function assertLengthInRange(string $field, string $value): void
    {
        [$min, $max] = self::LENGTHS[$field];
        $length = mb_strlen($value);
        if ($length < $min || $length > $max) {
            throw InvalidMemberProfileException::lengthOutOfRange($field, $min, $max);
        }
    }
}
