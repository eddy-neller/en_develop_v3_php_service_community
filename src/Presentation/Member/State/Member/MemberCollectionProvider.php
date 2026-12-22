<?php

declare(strict_types=1);

namespace App\Presentation\Member\State\Member;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Member\UseCase\Query\DisplayListMember\DisplayListMemberQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Member\ApiResource\MemberResource;
use App\Presentation\Member\Presenter\MemberResourcePresenter;
use App\Presentation\Shared\State\CollectionParameterNormalizerTrait;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;

/**
 * La liste des membres (`/members`, administrateur) et l'annuaire (`/members/others`), dont le
 * porteur du jeton est retiré.
 */
final readonly class MemberCollectionProvider implements ProviderInterface
{
    use CollectionParameterNormalizerTrait;
    use TargetMemberTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private MemberResourcePresenter $presenter,
        private Security $security,
    ) {
    }

    /**
     * @return list<MemberResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $filters = $context['filters'] ?? [];
        if (!is_array($filters)) {
            $filters = [];
        }

        $search = $filters['q'] ?? null;

        $output = $this->queryBus->dispatch(new DisplayListMemberQuery(
            search: is_string($search) ? $search : null,
            page: $this->normalizePaginationParameter($filters['page'] ?? null),
            itemsPerPage: $this->normalizePaginationParameter($filters['itemsPerPage'] ?? null),
            orderBy: $this->normalizeOrderBy($filters['order'] ?? null, DisplayListMemberQuery::SORT_FIELDS),
            excludedUserAccountId: MemberResource::OTHERS_OPERATION_NAME === $operation->getName()
                ? $this->targetUserAccountId([])
                : null,
        ));

        $request = $context['request'] ?? null;
        if ($request instanceof Request) {
            $request->attributes->set('_total_items', $output->totalItems);
            $request->attributes->set('_total_pages', $output->totalPages);
        }

        $items = [];
        foreach ($output->items as $member) {
            $items[] = $this->presenter->toResource($member);
        }

        return $items;
    }

    protected function getSecurity(): Security
    {
        return $this->security;
    }
}
