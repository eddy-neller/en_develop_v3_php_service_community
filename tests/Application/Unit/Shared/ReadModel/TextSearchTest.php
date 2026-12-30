<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Shared\ReadModel;

use App\Application\Shared\ReadModel\TextSearch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TextSearchTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, list<?string>, bool}>
     */
    public static function searches(): iterable
    {
        yield 'absent' => [null, ['Paysage'], true];
        yield 'blank' => ['  ', ['Paysage', null], true];
        yield 'part of the text, whatever the case' => [' SAGE ', ['Paysage'], true];
        yield 'accented, whatever the case' => ['NOËL', ['Noël - Local'], true];
        yield 'without its accents' => ['annee 70', ['Année 70'], true];
        yield 'with an accent the text lacks' => ['pàysage', ['Paysage'], true];
        yield 'a ligature as two letters' => ['OEUVRE', ["Chef-d'œuvre"], true];
        yield 'two letters as a ligature' => ['cœx', ['Coexister'], true];
        yield 'an accented ligature' => ['aegir', ['Ǽgir'], true];
        yield 'one letter of a ligature is not enough' => ['cour', ['Cœur'], false];
        yield 'symbols' => ['r&b', ['Rap - R&B'], true];
        yield 'in another of the texts' => ['foret', ['Paysage', 'En forêt'], true];
        yield 'in none of them' => ['manga', ['Paysage', null], false];
        yield 'symbols are not dropped' => ['p&', ['Paysage'], false];
    }

    /**
     * @param list<?string> $texts
     */
    #[DataProvider('searches')]
    public function testMatches(?string $search, array $texts, bool $expected): void
    {
        $this->assertSame($expected, TextSearch::fromRaw($search)->matches(...$texts));
    }
}
