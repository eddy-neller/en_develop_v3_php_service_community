<?php

declare(strict_types=1);

namespace App\Tests\Domain\Mailbox\Unit\ValueObject;

use App\Domain\Mailbox\ValueObject\ReceivedMessageState;
use PHPUnit\Framework\TestCase;
use ValueError;

final class ReceivedMessageStateTest extends TestCase
{
    /**
     * Les valeurs sont persistées telles quelles dans `mailbox_received_message.state`, et ce sont
     * celles de l'API en_develop_v2 : les renommer orphelinerait les lignes et changerait le contrat.
     */
    public function testValuesAreThePersistedOnes(): void
    {
        $this->assertSame(
            ['unread', 'read', 'archived', 'deleted'],
            array_map(static fn (ReceivedMessageState $state): string => $state->value, ReceivedMessageState::cases()),
        );
    }

    public function testFromRejectsAnUnknownValue(): void
    {
        $this->expectException(ValueError::class);

        ReceivedMessageState::from('spam');
    }
}
