<?php

declare(strict_types=1);

namespace App\Presentation\Survey\State\Question;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Application\Survey\UseCase\Command\UpdateQuestion\UpdateQuestionCommand;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Presentation\Survey\ApiResource\SurveyQuestionResource;
use App\Presentation\Survey\Dto\Question\QuestionPatchInput;
use App\Presentation\Survey\Presenter\SurveyResourcePresenter;
use LogicException;

final readonly class QuestionPatchProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private SurveyResourcePresenter $presenter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): SurveyQuestionResource
    {
        if (!$data instanceof QuestionPatchInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $questionId = $uriVariables['id'] ?? null;

        if (!is_string($questionId) || '' === $questionId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $output = $this->commandBus->dispatch(new UpdateQuestionCommand(
            questionId: $questionId,
            title: $data->title,
            answers: null !== $data->answers
                ? array_map(static fn (array $answer): array => ['id' => $answer['id'] ?? null, 'title' => $answer['title']], $data->answers)
                : null,
            published: $data->published,
        ));

        return $this->presenter->toQuestionResource($output);
    }
}
