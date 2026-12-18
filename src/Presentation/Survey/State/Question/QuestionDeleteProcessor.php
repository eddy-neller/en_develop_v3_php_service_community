<?php

declare(strict_types=1);

namespace App\Presentation\Survey\State\Question;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Application\Survey\UseCase\Command\DeleteQuestion\DeleteQuestionCommand;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class QuestionDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $questionId = $uriVariables['id'] ?? null;

        if (!is_string($questionId) || '' === $questionId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $this->commandBus->dispatch(new DeleteQuestionCommand($questionId));
    }
}
