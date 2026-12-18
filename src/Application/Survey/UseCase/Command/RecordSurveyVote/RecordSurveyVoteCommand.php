<?php

declare(strict_types=1);

namespace App\Application\Survey\UseCase\Command\RecordSurveyVote;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class RecordSurveyVoteCommand implements CommandInterface
{
    public function __construct(
        public string $answerId,
    ) {
    }
}
