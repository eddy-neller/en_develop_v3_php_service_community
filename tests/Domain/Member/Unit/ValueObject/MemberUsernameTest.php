<?php

declare(strict_types=1);

namespace App\Tests\Domain\Member\Unit\ValueObject;

use App\Domain\Member\Exception\InvalidMemberUsernameException;
use App\Domain\Member\ValueObject\MemberUsername;
use PHPUnit\Framework\TestCase;

final class MemberUsernameTest extends TestCase
{
    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('venom', MemberUsername::fromString('  venom ')->toString());
    }

    public function testFromStringAcceptsASingleCharacter(): void
    {
        // Plus large que l'emetteur : ce service recoit un pseudo deja valide, il ne le juge pas.
        $this->assertSame('v', MemberUsername::fromString('v')->toString());
    }

    public function testFromStringThrowsWhenEmpty(): void
    {
        $this->expectException(InvalidMemberUsernameException::class);
        $this->expectExceptionMessage('The username cannot be empty.');

        MemberUsername::fromString('   ');
    }

    public function testFromStringThrowsWhenTooLong(): void
    {
        $this->expectException(InvalidMemberUsernameException::class);
        $this->expectExceptionMessage('The username must be at most 100 characters long.');

        MemberUsername::fromString(str_repeat('a', MemberUsername::MAX_LENGTH + 1));
    }

    public function testFromStringAcceptsTheMaximumLength(): void
    {
        $this->assertSame(MemberUsername::MAX_LENGTH, mb_strlen(MemberUsername::fromString(str_repeat('é', MemberUsername::MAX_LENGTH))->toString()));
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(MemberUsername::fromString('venom')->equals(MemberUsername::fromString('venom')));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(MemberUsername::fromString('venom')->equals(MemberUsername::fromString('Venom')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('venom', (string) MemberUsername::fromString('venom'));
    }
}
