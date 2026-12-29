<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Slug;

use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Domain\SharedKernel\Exception\InvalidSlugException;
use App\Domain\SharedKernel\ValueObject\Slug;
use Symfony\Component\String\Slugger\AsciiSlugger;

final readonly class SymfonySlugGenerator implements SlugGeneratorInterface
{
    private AsciiSlugger $slugger;

    public function __construct(
        ?AsciiSlugger $slugger = null,
    ) {
        $this->slugger = $slugger ?? new AsciiSlugger();
    }

    public function generate(string $value): Slug
    {
        $slug = $this->slugger->slug($value)->lower()->toString();

        if ('' === $slug) {
            throw InvalidSlugException::nothingToSlug();
        }

        // La translittération allonge (« œ » → « oe ») : un titre valide peut dépasser la limite. Le
        // slug est en ASCII, on le coupe donc à l'octet près, sans laisser de tiret au bout.
        return Slug::fromString(rtrim(substr($slug, 0, Slug::MAX_LENGTH), '-'));
    }
}
