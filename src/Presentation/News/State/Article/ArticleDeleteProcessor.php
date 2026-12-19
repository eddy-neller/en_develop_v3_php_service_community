<?php

declare(strict_types=1);

namespace App\Presentation\News\State\Article;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\News\UseCase\Command\DeleteArticle\DeleteArticleCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class ArticleDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private NewsReader $reader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $articleId = $uriVariables['id'] ?? null;

        if (!is_string($articleId) || '' === $articleId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $this->commandBus->dispatch(new DeleteArticleCommand(
            articleId: $articleId,
            editorId: $this->reader->userAccountId(),
            isAdministrator: $this->reader->isAdministrator(),
        ));
    }
}
