<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Shared\ReadModel;

use App\Application\Shared\ReadModel\TitleSearch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TitleSearchTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, string, string, bool}>
     */
    public static function searches(): iterable
    {
        yield 'absent' => [null, 'Paysage', 'paysage', true];
        yield 'blank' => ['  ', 'Paysage', 'paysage', true];
        yield 'part of the title, whatever the case' => [' SAGE ', 'Paysage', 'paysage', true];
        yield 'accented, whatever the case' => ['NOËL', 'Noël - Local', 'noel-local', true];
        yield 'without its accents' => ['noel', 'Noël - Local', 'noel-local', true];
        yield 'several words without accents' => ['annee 70', 'Année 70', 'annee-70', true];
        yield 'symbols of the title' => ['r&b', 'Rap - R&B', 'rap-r-b', true];
        yield 'another title' => ['manga', 'Paysage', 'paysage', false];
        yield 'symbols are not dropped' => ['p&', 'Paysage', 'paysage', false];
        yield 'a lone hyphen' => ['-', 'Paysage', 'paysage', false];
    }

    #[DataProvider('searches')]
    public function testMatches(?string $search, string $title, string $slug, bool $expected): void
    {
        $this->assertSame($expected, TitleSearch::fromRaw($search)->matches($title, $slug));
    }
}
