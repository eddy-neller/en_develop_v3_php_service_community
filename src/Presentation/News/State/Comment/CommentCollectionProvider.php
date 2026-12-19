<?php

declare(strict_types=1);

namespace App\Presentation\News\State\Comment;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\News\UseCase\Query\DisplayListComment\DisplayListCommentQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\News\ApiResource\CommentResource;
use App\Presentation\News\Presenter\NewsResourcePresenter;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\Shared\State\CollectionParameterNormalizerTrait;
use Symfony\Component\HttpFoundation\Request;

/**
 * Les commentaires d'un article, du plus ancien au plus récent. Le filtre `article` est
 * obligatoire : absent, l'identifiant vide est refusé par le cas d'usage (422).
 */
final readonly class CommentCollectionProvider implements ProviderInterface
{
    use CollectionParameterNormalizerTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private NewsResourcePresenter $presenter,
        private NewsReader $reader,
    ) {
    }

    /**
     * @return list<CommentResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $filters = $context['filters'] ?? [];
        if (!is_array($filters)) {
            $filters = [];
        }

        $article = $filters['article'] ?? null;

        $output = $this->queryBus->dispatch(new DisplayListCommentQuery(
            articleId: is_string($article) ? $article : '',
            page: $this->normalizePaginationParameter($filters['page'] ?? null),
            itemsPerPage: $this->normalizePaginationParameter($filters['itemsPerPage'] ?? null),
            viewerId: $this->reader->userAccountId(),
            includeUnpublished: $this->reader->isAdministrator(),
        ));

        $request = $context['request'] ?? null;
        if ($request instanceof Request) {
            $request->attributes->set('_total_items', $output->totalItems);
            $request->attributes->set('_total_pages', $output->totalPages);
        }

        return array_map($this->presenter->toCommentResource(...), $output->items);
    }
}
