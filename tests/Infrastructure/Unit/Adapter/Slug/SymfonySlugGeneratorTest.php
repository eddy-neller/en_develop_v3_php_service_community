<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Adapter\Slug;

use App\Domain\SharedKernel\Exception\InvalidSlugException;
use App\Infrastructure\Adapter\Slug\SymfonySlugGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SymfonySlugGeneratorTest extends TestCase
{
    public function testGenerateLowercasesAndTransliterates(): void
    {
        $this->assertSame('radio-frequence-atlantique', new SymfonySlugGenerator()->generate('Radio Fréquence Atlantique')->toString());
    }

    public function testGenerateDropsPunctuation(): void
    {
        $this->assertSame('night-2-night', new SymfonySlugGenerator()->generate('Night 2 Night !')->toString());
    }

    public function testGenerateCutsAtTheMaximumLength(): void
    {
        $this->assertSame(str_repeat('oe', 64), new SymfonySlugGenerator()->generate(str_repeat('œ', 100))->toString());
    }

    public function testGenerateLeavesNoTrailingHyphenWhenCutting(): void
    {
        $slug = new SymfonySlugGenerator()->generate(str_repeat('a', 127) . ' bcd');

        $this->assertSame(str_repeat('a', 127), $slug->toString());
    }

    #[DataProvider('provideTextsWithoutLetterOrDigit')]
    public function testGenerateRefusesATextWithoutLetterOrDigit(string $value): void
    {
        $this->expectException(InvalidSlugException::class);
        $this->expectExceptionMessage('The title or name must contain at least one letter or digit.');

        new SymfonySlugGenerator()->generate($value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTextsWithoutLetterOrDigit(): iterable
    {
        yield 'punctuation' => ['!!!'];
        yield 'emojis' => ['🎉🎉🎉'];
        yield 'non-breaking spaces' => ["\u{a0}\u{a0}"];
    }
}
