<?php

declare(strict_types=1);

namespace App\Tests\Domain\Survey\Unit\ValueObject;

use App\Domain\Survey\ValueObject\AnswerDraft;
use App\Domain\Survey\ValueObject\AnswerId;
use App\Domain\Survey\ValueObject\AnswerTitle;
use PHPUnit\Framework\TestCase;

final class AnswerDraftTest extends TestCase
{
    private const string ANSWER_ID = '550e8400-e29b-41d4-a716-446655440000';

    private const string OTHER_ID = '550e8400-e29b-41d4-a716-446655440001';

    public function testExistingDesignatesAnAnswerOfTheQuestion(): void
    {
        $draft = AnswerDraft::existing(AnswerId::fromString(self::ANSWER_ID), AnswerTitle::fromString('PHP'));

        $this->assertSame(self::ANSWER_ID, $draft->getId()->toString());
        $this->assertSame('PHP', $draft->getTitle()->toString());
        $this->assertTrue($draft->isExisting());
    }

    public function testFreshDesignatesANewAnswer(): void
    {
        $draft = AnswerDraft::fresh(AnswerId::fromString(self::ANSWER_ID), AnswerTitle::fromString('PHP'));

        $this->assertSame(self::ANSWER_ID, $draft->getId()->toString());
        $this->assertSame('PHP', $draft->getTitle()->toString());
        $this->assertFalse($draft->isExisting());
    }

    public function testEqualsComparesIdTitleAndOrigin(): void
    {
        $id = AnswerId::fromString(self::ANSWER_ID);
        $title = AnswerTitle::fromString('PHP');
        $draft = AnswerDraft::existing($id, $title);

        $this->assertTrue($draft->equals(AnswerDraft::existing(AnswerId::fromString(self::ANSWER_ID), AnswerTitle::fromString('PHP'))));
        $this->assertFalse($draft->equals(AnswerDraft::fresh($id, $title)));
        $this->assertFalse($draft->equals(AnswerDraft::existing(AnswerId::fromString(self::OTHER_ID), $title)));
        $this->assertFalse($draft->equals(AnswerDraft::existing($id, AnswerTitle::fromString('Python'))));
    }
}
