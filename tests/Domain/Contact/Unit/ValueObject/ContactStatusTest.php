<?php

declare(strict_types=1);

namespace App\Tests\Domain\Contact\Unit\ValueObject;

use App\Domain\Contact\ValueObject\ContactStatus;
use PHPUnit\Framework\TestCase;
use ValueError;

final class ContactStatusTest extends TestCase
{
    /**
     * Les valeurs sont persistées telles quelles dans `contact.status`, et ce sont celles de l'API
     * en_develop_v2 : les renommer orphelinerait les lignes existantes et changerait le contrat.
     */
    public function testValuesAreThePersistedOnes(): void
    {
        $this->assertSame('asked', ContactStatus::Asked->value);
        $this->assertSame('accepted', ContactStatus::Accepted->value);
        $this->assertSame('ignored', ContactStatus::Ignored->value);
    }

    public function testFromRestoresAPersistedValue(): void
    {
        $this->assertSame(ContactStatus::Ignored, ContactStatus::from('ignored'));
    }

    public function testFromRejectsAnUnknownValue(): void
    {
        $this->expectException(ValueError::class);

        ContactStatus::from('blocked');
    }

    public function testOnlyAcceptedAndIgnoredAreAnswers(): void
    {
        $this->assertFalse(ContactStatus::Asked->isAnswer());
        $this->assertTrue(ContactStatus::Accepted->isAnswer());
        $this->assertTrue(ContactStatus::Ignored->isAnswer());
    }
}
