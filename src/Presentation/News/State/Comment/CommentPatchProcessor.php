<?php

declare(strict_types=1);

namespace App\Presentation\News\State\Comment;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\News\UseCase\Command\EditComment\EditCommentCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\News\ApiResource\CommentResource;
use App\Presentation\News\Dto\Comment\CommentPatchInput;
use App\Presentation\News\Presenter\NewsResourcePresenter;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class CommentPatchProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private NewsResourcePresenter $presenter,
        private NewsReader $reader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): CommentResource
    {
        if (!$data instanceof CommentPatchInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $commentId = $uriVariables['id'] ?? null;

        if (!is_string($commentId) || '' === $commentId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $output = $this->commandBus->dispatch(new EditCommentCommand(
            commentId: $commentId,
            editorId: $this->reader->userAccountId(),
            isModerator: $this->reader->isModerator(),
            content: $data->content,
        ));

        return $this->presenter->toCommentResource($output);
    }
}
