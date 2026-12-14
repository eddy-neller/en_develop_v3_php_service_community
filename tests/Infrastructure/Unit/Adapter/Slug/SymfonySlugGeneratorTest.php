<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Adapter\Slug;

use App\Infrastructure\Adapter\Slug\SymfonySlugGenerator;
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
}
