<?php

declare(strict_types=1);

namespace App\Presentation\Forum\State\Post;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Forum\UseCase\Query\DisplayListPost\DisplayListPostQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Forum\ApiResource\ForumPostResource;
use App\Presentation\Forum\Presenter\ForumResourcePresenter;
use App\Presentation\Shared\State\CollectionParameterNormalizerTrait;
use Symfony\Component\HttpFoundation\Request;

/**
 * Les messages d'un sujet. Le filtre `topic` est obligatoire : absent, l'identifiant vide est
 * refusé par le cas d'usage (422).
 */
final readonly class PostCollectionProvider implements ProviderInterface
{
    use CollectionParameterNormalizerTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private ForumResourcePresenter $presenter,
    ) {
    }

    /**
     * @return list<ForumPostResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $filters = $context['filters'] ?? [];
        if (!is_array($filters)) {
            $filters = [];
        }

        $topic = $filters['topic'] ?? null;

        $output = $this->queryBus->dispatch(new DisplayListPostQuery(
            topicId: is_string($topic) ? $topic : '',
            page: $this->normalizePaginationParameter($filters['page'] ?? null),
            itemsPerPage: $this->normalizePaginationParameter($filters['itemsPerPage'] ?? null),
        ));

        $request = $context['request'] ?? null;
        if ($request instanceof Request) {
            $request->attributes->set('_total_items', $output->totalItems);
            $request->attributes->set('_total_pages', $output->totalPages);
        }

        return array_map($this->presenter->toPostResource(...), $output->items);
    }
}
