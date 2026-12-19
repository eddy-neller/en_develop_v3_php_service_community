<?php

declare(strict_types=1);

namespace App\Presentation\News\State\Comment;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\News\UseCase\Command\PostComment\PostCommentCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\News\ApiResource\CommentResource;
use App\Presentation\News\Dto\Comment\CommentPostInput;
use App\Presentation\News\Presenter\NewsResourcePresenter;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

/**
 * L'auteur est celui qui écrit, quel que soit le corps envoyé.
 */
final readonly class CommentPostProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private NewsResourcePresenter $presenter,
        private NewsReader $reader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): CommentResource
    {
        $authorId = $this->reader->userAccountId();

        if (!$data instanceof CommentPostInput || null === $authorId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $output = $this->commandBus->dispatch(new PostCommentCommand(
            articleId: $data->articleId,
            authorId: $authorId,
            content: $data->content,
        ));

        return $this->presenter->toCommentResource($output);
    }
}
