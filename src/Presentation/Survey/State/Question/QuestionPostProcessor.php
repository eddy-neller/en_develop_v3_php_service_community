<?php

declare(strict_types=1);

namespace App\Presentation\Survey\State\Question;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Application\Survey\UseCase\Command\CreateQuestion\CreateQuestionCommand;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Presentation\Survey\ApiResource\SurveyQuestionResource;
use App\Presentation\Survey\Dto\Question\QuestionPostInput;
use App\Presentation\Survey\Presenter\SurveyResourcePresenter;
use LogicException;

final readonly class QuestionPostProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private SurveyResourcePresenter $presenter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): SurveyQuestionResource
    {
        if (!$data instanceof QuestionPostInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $output = $this->commandBus->dispatch(new CreateQuestionCommand(
            title: $data->title,
            answers: array_map(static fn (array $answer): string => $answer['title'], $data->answers),
            published: $data->published,
        ));

        return $this->presenter->toQuestionResource($output);
    }
}
