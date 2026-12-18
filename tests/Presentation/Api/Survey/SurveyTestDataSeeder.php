<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Survey;

use App\Application\Shared\Port\TransactionalInterface;
use App\Application\Survey\Port\QuestionRepositoryInterface;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Domain\Survey\Model\Answer;
use App\Domain\Survey\Model\Question;
use App\Domain\Survey\ValueObject\AnswerId;
use App\Domain\Survey\ValueObject\AnswerTitle;
use App\Domain\Survey\ValueObject\QuestionId;
use App\Domain\Survey\ValueObject\QuestionTitle;
use DateTimeImmutable;

/**
 * Quatre questions, de la plus ancienne à la plus récente : les trois premières publiées, la
 * dernière non. L'ancre (`Question 1`) est la seule votée, ses réponses sont donc figées ; la
 * deuxième, publiée sans vote, se corrige librement.
 */
final readonly class SurveyTestDataSeeder
{
    public const string ANCHOR_ID = '7b3e52b4-d65d-4c5d-8c42-1e2f4c9b6a11';

    public const string ANCHOR_TITLE = 'Question 1';

    public const string ANCHOR_PHP = '7b3e52b4-d65d-4c5d-8c42-0000000000a1';

    public const string ANCHOR_PYTHON = '7b3e52b4-d65d-4c5d-8c42-0000000000a2';

    public const string ANCHOR_GO = '7b3e52b4-d65d-4c5d-8c42-0000000000a3';

    /** Votes de PHP, Python et Go. */
    public const array ANCHOR_VOTES = [5, 3, 0];

    public const string UNVOTED_ID = '9d5a74d6-f87f-4e7f-ae64-3a416ebd8c33';

    public const string UNVOTED_YES = '9d5a74d6-f87f-4e7f-ae64-0000000000b1';

    public const string UNVOTED_NO = '9d5a74d6-f87f-4e7f-ae64-0000000000b2';

    public const string PENDING_ID = '8c4f63c5-e76e-4d6e-9d53-2f305dac7b22';

    public const string PENDING_TITLE = 'Question 4';

    public const string PENDING_ANSWER = '8c4f63c5-e76e-4d6e-9d53-0000000000c1';

    public const int PUBLISHED_COUNT = 3;

    public function __construct(
        private QuestionRepositoryInterface $questions,
        private TransactionalInterface $transactional,
    ) {
    }

    public function seed(): void
    {
        $this->transactional->transactional(function (): void {
            $this->add(1, self::ANCHOR_ID, true, [
                [self::ANCHOR_PHP, 'PHP', self::ANCHOR_VOTES[0]],
                [self::ANCHOR_PYTHON, 'Python', self::ANCHOR_VOTES[1]],
                [self::ANCHOR_GO, 'Go', self::ANCHOR_VOTES[2]],
            ]);
            $this->add(2, self::UNVOTED_ID, true, [[self::UNVOTED_YES, 'Oui', 0], [self::UNVOTED_NO, 'Non', 0]]);
            $this->add(3, $this->questions->nextIdentity()->toString(), true, [
                [$this->questions->nextAnswerIdentity()->toString(), 'Matin', 0],
                [$this->questions->nextAnswerIdentity()->toString(), 'Soir', 0],
            ]);
            $this->add(4, self::PENDING_ID, false, [
                [self::PENDING_ANSWER, 'Bleu', 0],
                [$this->questions->nextAnswerIdentity()->toString(), 'Rouge', 0],
            ]);
        });
    }

    /**
     * @param list<array{string, string, int}> $answers
     */
    private function add(int $index, string $id, bool $published, array $answers): void
    {
        $createdAt = new DateTimeImmutable(sprintf('2026-01-%02d 10:00:00', $index));

        $this->questions->add(Question::reconstitute(
            id: QuestionId::fromString($id),
            title: QuestionTitle::fromString('Question ' . $index),
            slug: Slug::fromString('question-' . $index),
            published: $published,
            answers: array_map(
                static fn (array $answer): Answer => Answer::reconstitute(AnswerId::fromString($answer[0]), AnswerTitle::fromString($answer[1]), $answer[2]),
                $answers,
            ),
            createdAt: $createdAt,
            updatedAt: $createdAt,
        ));
    }
}
