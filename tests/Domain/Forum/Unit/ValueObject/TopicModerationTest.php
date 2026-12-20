<?php

declare(strict_types=1);

namespace App\Tests\Domain\Forum\Unit\ValueObject;

use App\Domain\Forum\ValueObject\TopicModeration;
use PHPUnit\Framework\TestCase;
use ValueError;

final class TopicModerationTest extends TestCase
{
    /**
     * Les valeurs sont celles que l'API reçoit (`POST /forum/topics/moderate`) et que porte
     * l'événement : les renommer casserait le contrat.
     */
    public function testValuesAreThePublicOnes(): void
    {
        $this->assertSame(['open', 'close', 'pin', 'unpin'], array_map(
            static fn (TopicModeration $moderation): string => $moderation->value,
            TopicModeration::cases(),
        ));
    }

    public function testFromRejectsAnUnknownAction(): void
    {
        $this->expectException(ValueError::class);

        TopicModeration::from('lock');
    }
}
