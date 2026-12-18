<?php

declare(strict_types=1);

namespace App\Application\Survey\UseCase\Command\DeleteQuestion;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class DeleteQuestionCommand implements CommandInterface
{
    public function __construct(
        public string $questionId,
    ) {
    }
}
