<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Survey;

use App\Domain\SharedKernel\ValueObject\Slug;
use App\Domain\Survey\Model\Answer;
use App\Domain\Survey\Model\Question;
use App\Domain\Survey\ValueObject\AnswerId;
use App\Domain\Survey\ValueObject\AnswerTitle;
use App\Domain\Survey\ValueObject\QuestionId;
use App\Domain\Survey\ValueObject\QuestionTitle;
use DateTimeImmutable;

trait QuestionFactoryTrait
{
    private const string QUESTION_ID = '550e8400-e29b-41d4-a716-446655440000';

    private const string ANSWER_A = '550e8400-e29b-41d4-a716-4466554400a1';

    private const string ANSWER_B = '550e8400-e29b-41d4-a716-4466554400b2';

    private function createQuestion(bool $published = true, int $votesA = 3, int $votesB = 4): Question
    {
        return Question::reconstitute(
            id: QuestionId::fromString(self::QUESTION_ID),
            title: QuestionTitle::fromString('Votre langage préféré ?'),
            slug: Slug::fromString('votre-langage-prefere'),
            published: $published,
            answers: [
                Answer::reconstitute(AnswerId::fromString(self::ANSWER_A), AnswerTitle::fromString('PHP'), $votesA),
                Answer::reconstitute(AnswerId::fromString(self::ANSWER_B), AnswerTitle::fromString('Python'), $votesB),
            ],
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
    }
}
