<?php

declare(strict_types=1);

namespace App\Presentation\News\State\Article;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\News\UseCase\Query\DisplayArticle\DisplayArticleQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\News\ApiResource\ArticleResource;
use App\Presentation\News\Presenter\NewsResourcePresenter;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Presentation\Shared\State\RequestLocaleTrait;
use LogicException;

final readonly class ArticleGetProvider implements ProviderInterface
{
    use RequestLocaleTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private NewsResourcePresenter $presenter,
        private NewsReader $reader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ArticleResource
    {
        $articleId = $uriVariables['id'] ?? null;

        if (!is_string($articleId) || '' === $articleId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $article = $this->queryBus->dispatch(new DisplayArticleQuery(
            articleId: $articleId,
            viewerId: $this->reader->userAccountId(),
            includeUnpublished: $this->reader->isAdministrator(),
        ));

        return $this->presenter->toArticleResource($article, $this->requestLocale($context));
    }
}
