<?php

declare(strict_types=1);

namespace App\Tests\Domain\Member\Unit\ValueObject;

use App\Domain\Member\ValueObject\MemberStatus;
use PHPUnit\Framework\TestCase;
use ValueError;

final class MemberStatusTest extends TestCase
{
    /**
     * Les valeurs sont persistees telles quelles dans `member.status` : les renommer orphelinerait
     * les lignes existantes.
     */
    public function testValuesAreThePersistedOnes(): void
    {
        $this->assertSame('active', MemberStatus::Active->value);
        $this->assertSame('deleted', MemberStatus::Deleted->value);
    }

    public function testFromRestoresAPersistedValue(): void
    {
        $this->assertSame(MemberStatus::Deleted, MemberStatus::from('deleted'));
    }

    public function testFromRejectsAnUnknownValue(): void
    {
        $this->expectException(ValueError::class);

        MemberStatus::from('suspended');
    }
}
