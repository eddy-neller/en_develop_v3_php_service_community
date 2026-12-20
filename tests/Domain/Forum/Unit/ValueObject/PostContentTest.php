<?php

declare(strict_types=1);

namespace App\Tests\Domain\Forum\Unit\ValueObject;

use App\Domain\Forum\Exception\InvalidPostContentException;
use App\Domain\Forum\ValueObject\PostContent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PostContentTest extends TestCase
{
    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('Bonjour à tous !', PostContent::fromString(' Bonjour à tous ! ')->toString());
    }

    public function testFromStringAcceptsTheBounds(): void
    {
        $this->assertSame(5, mb_strlen(PostContent::fromString(str_repeat('é', 5))->toString()));
        $this->assertSame(1000, mb_strlen(PostContent::fromString(str_repeat('é', 1000))->toString()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'empty' => ['   ', 'The content cannot be empty.'];
        yield 'too short' => [str_repeat('a', 4), 'The content must be at least 5 characters long.'];
        yield 'too long' => [str_repeat('a', 1001), 'The content must be at most 1000 characters long.'];
    }

    #[DataProvider('invalidValues')]
    public function testFromStringRejectsAnInvalidValue(string $value, string $message): void
    {
        $this->expectException(InvalidPostContentException::class);
        $this->expectExceptionMessage($message);

        PostContent::fromString($value);
    }

    public function testEqualsComparesTheValue(): void
    {
        $this->assertTrue(PostContent::fromString('Bonjour à tous !')->equals(PostContent::fromString('Bonjour à tous ! ')));
        $this->assertFalse(PostContent::fromString('Bonjour à tous !')->equals(PostContent::fromString('Merci pour la réponse.')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('Bonjour à tous !', (string) PostContent::fromString('Bonjour à tous !'));
    }
}
