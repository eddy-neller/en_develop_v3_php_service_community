<?php

declare(strict_types=1);

namespace App\Presentation\Forum\State\Post;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Forum\UseCase\Command\EditPost\EditPostCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\ApiResource\ForumPostResource;
use App\Presentation\Forum\Dto\Post\PostPatchInput;
use App\Presentation\Forum\Presenter\ForumResourcePresenter;
use App\Presentation\Forum\Security\ForumReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class PostPatchProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ForumResourcePresenter $presenter,
        private ForumReader $reader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ForumPostResource
    {
        if (!$data instanceof PostPatchInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $postId = $uriVariables['id'] ?? null;

        if (!is_string($postId) || '' === $postId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toPostResource($this->commandBus->dispatch(new EditPostCommand(
            postId: $postId,
            editorId: $this->reader->userAccountId(),
            isModerator: $this->reader->isModerator(),
            content: $data->content,
        )));
    }
}
