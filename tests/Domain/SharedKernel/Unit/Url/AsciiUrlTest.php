<?php

declare(strict_types=1);

namespace App\Tests\Domain\SharedKernel\Unit\Url;

use App\Domain\SharedKernel\Url\AsciiUrl;
use PHPUnit\Framework\TestCase;

final class AsciiUrlTest extends TestCase
{
    public function testOnlyTheForeignLettersAndDigitsAreReplaced(): void
    {
        $this->assertSame('https://example.com/a?b=1#c', AsciiUrl::of('https://example.com/a?b=1#c'));
        $this->assertSame('https://exaample.com/ata', AsciiUrl::of('https://exaämple.com/été'));
        $this->assertSame('https://aa.com/', AsciiUrl::of('https://東京.com/'));
    }

    public function testAnInvisibleCharacterIsKeptSoThatTheUrlIsRefused(): void
    {
        foreach (["https://example.com/\u{A0}", "https://example.com/\u{202E}", "https://example.com/\u{200B}", "https://example.com/\xFF"] as $url) {
            $this->assertSame($url, AsciiUrl::of($url));
        }
    }
}
