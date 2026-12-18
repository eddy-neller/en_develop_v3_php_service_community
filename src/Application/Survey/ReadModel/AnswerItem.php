<?php

declare(strict_types=1);

namespace App\Application\Survey\ReadModel;

use App\Domain\Survey\Model\Answer;

final readonly class AnswerItem
{
    /**
     * @param int $position rang dans la question, à partir de 0
     */
    public function __construct(
        public string $id,
        public string $title,
        public int $position,
        public int $voteCount,
    ) {
    }

    public static function fromAnswer(Answer $answer, int $position): self
    {
        return new self(
            id: $answer->getId()->toString(),
            title: $answer->getTitle()->toString(),
            position: $position,
            voteCount: $answer->getVoteCount(),
        );
    }
}
