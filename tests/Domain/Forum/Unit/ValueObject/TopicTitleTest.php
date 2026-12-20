<?php

declare(strict_types=1);

namespace App\Tests\Domain\Forum\Unit\ValueObject;

use App\Domain\Forum\Exception\InvalidTopicTitleException;
use App\Domain\Forum\ValueObject\TopicTitle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TopicTitleTest extends TestCase
{
    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('Bienvenue sur le forum', TopicTitle::fromString(' Bienvenue sur le forum ')->toString());
    }

    public function testFromStringAcceptsTheBounds(): void
    {
        $this->assertSame(5, mb_strlen(TopicTitle::fromString(str_repeat('é', 5))->toString()));
        $this->assertSame(80, mb_strlen(TopicTitle::fromString(str_repeat('é', 80))->toString()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'empty' => ['   ', 'The title cannot be empty.'];
        yield 'too short' => [str_repeat('a', 4), 'The title must be at least 5 characters long.'];
        yield 'too long' => [str_repeat('a', 81), 'The title must be at most 80 characters long.'];
    }

    #[DataProvider('invalidValues')]
    public function testFromStringRejectsAnInvalidValue(string $value, string $message): void
    {
        $this->expectException(InvalidTopicTitleException::class);
        $this->expectExceptionMessage($message);

        TopicTitle::fromString($value);
    }

    public function testEqualsComparesTheValue(): void
    {
        $this->assertTrue(TopicTitle::fromString('Bienvenue sur le forum')->equals(TopicTitle::fromString('Bienvenue sur le forum ')));
        $this->assertFalse(TopicTitle::fromString('Bienvenue sur le forum')->equals(TopicTitle::fromString('Règles de vie')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('Bienvenue sur le forum', (string) TopicTitle::fromString('Bienvenue sur le forum'));
    }
}
