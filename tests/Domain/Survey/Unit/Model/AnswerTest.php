<?php

declare(strict_types=1);

namespace App\Tests\Domain\Survey\Unit\Model;

use App\Domain\Survey\Model\Answer;
use App\Domain\Survey\ValueObject\AnswerId;
use App\Domain\Survey\ValueObject\AnswerTitle;
use LogicException;
use PHPUnit\Framework\TestCase;

final class AnswerTest extends TestCase
{
    private const string ANSWER_ID = '550e8400-e29b-41d4-a716-446655440000';

    public function testCreateBuildsAnAnswerWithoutVotes(): void
    {
        $answer = Answer::create(AnswerId::fromString(self::ANSWER_ID), AnswerTitle::fromString('PHP'));

        $this->assertSame(self::ANSWER_ID, $answer->getId()->toString());
        $this->assertSame('PHP', $answer->getTitle()->toString());
        $this->assertSame(0, $answer->getVoteCount());
    }

    public function testReconstituteRestoresTheVotes(): void
    {
        $answer = Answer::reconstitute(AnswerId::fromString(self::ANSWER_ID), AnswerTitle::fromString('PHP'), 42);

        $this->assertSame(42, $answer->getVoteCount());
    }

    public function testReconstituteRefusesANegativeVoteCount(): void
    {
        $this->expectException(LogicException::class);

        Answer::reconstitute(AnswerId::fromString(self::ANSWER_ID), AnswerTitle::fromString('PHP'), -1);
    }

    public function testRetitledKeepsIdAndVotesAndLeavesTheOriginalUntouched(): void
    {
        $answer = Answer::reconstitute(AnswerId::fromString(self::ANSWER_ID), AnswerTitle::fromString('PHP'), 3);

        $retitled = $answer->retitled(AnswerTitle::fromString('PHP 8'));

        $this->assertSame(self::ANSWER_ID, $retitled->getId()->toString());
        $this->assertSame('PHP 8', $retitled->getTitle()->toString());
        $this->assertSame(3, $retitled->getVoteCount());
        $this->assertSame('PHP', $answer->getTitle()->toString());
    }
}
