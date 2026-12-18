<?php

declare(strict_types=1);

namespace App\Application\Survey\ReadModel;

use App\Domain\Survey\Model\Question;
use DateTimeImmutable;

/**
 * La question avec ses réponses, dans l'ordre d'affichage. `published` n'est montré qu'à
 * l'administrateur, par la Presentation.
 */
final readonly class QuestionItem
{
    /**
     * @param list<AnswerItem> $answers
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $slug,
        public bool $published,
        public int $voteCount,
        public array $answers,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromQuestion(Question $question): self
    {
        return new self(
            id: $question->getId()->toString(),
            title: $question->getTitle()->toString(),
            slug: $question->getSlug()->toString(),
            published: $question->isPublished(),
            voteCount: $question->getVoteCount(),
            answers: array_map(
                AnswerItem::fromAnswer(...),
                $question->getAnswers(),
                array_keys($question->getAnswers()),
            ),
            createdAt: $question->getCreatedAt(),
            updatedAt: $question->getUpdatedAt(),
        );
    }
}
