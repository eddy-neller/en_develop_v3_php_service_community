<?php

declare(strict_types=1);

namespace App\Presentation\News\State\Article;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\News\UseCase\Command\UpdateArticle\UpdateArticleCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\News\ApiResource\ArticleResource;
use App\Presentation\News\Dto\Article\ArticlePatchInput;
use App\Presentation\News\Presenter\NewsResourcePresenter;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Presentation\Shared\State\RequestLocaleTrait;
use LogicException;

final readonly class ArticlePatchProcessor implements ProcessorInterface
{
    use RequestLocaleTrait;

    public function __construct(
        private CommandBusInterface $commandBus,
        private NewsResourcePresenter $presenter,
        private NewsReader $reader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ArticleResource
    {
        if (!$data instanceof ArticlePatchInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $articleId = $uriVariables['id'] ?? null;

        if (!is_string($articleId) || '' === $articleId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $output = $this->commandBus->dispatch(new UpdateArticleCommand(
            articleId: $articleId,
            editorId: $this->reader->userAccountId(),
            isAdministrator: $this->reader->isAdministrator(),
            title: $data->title,
            content: $data->content,
            published: $data->published,
        ));

        return $this->presenter->toArticleResource($output, $this->requestLocale($context));
    }
}
