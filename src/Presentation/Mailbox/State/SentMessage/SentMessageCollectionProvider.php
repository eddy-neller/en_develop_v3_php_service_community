<?php

declare(strict_types=1);

namespace App\Presentation\Mailbox\State\SentMessage;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Mailbox\UseCase\Query\DisplayListSentMessage\DisplayListSentMessageQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Mailbox\ApiResource\MailboxSentMessageResource;
use App\Presentation\Mailbox\Presenter\MailboxResourcePresenter;
use App\Presentation\Mailbox\Security\CurrentMember;
use App\Presentation\Shared\State\CollectionParameterNormalizerTrait;
use Symfony\Component\HttpFoundation\Request;

final readonly class SentMessageCollectionProvider implements ProviderInterface
{
    use CollectionParameterNormalizerTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private MailboxResourcePresenter $presenter,
        private CurrentMember $currentMember,
    ) {
    }

    /**
     * @return list<MailboxSentMessageResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $filters = $context['filters'] ?? [];

        if (!is_array($filters)) {
            $filters = [];
        }

        $output = $this->queryBus->dispatch(new DisplayListSentMessageQuery(
            memberId: $this->currentMember->userAccountId(),
            page: $this->normalizePaginationParameter($filters['page'] ?? null),
            itemsPerPage: $this->normalizePaginationParameter($filters['itemsPerPage'] ?? null),
        ));

        $request = $context['request'] ?? null;

        if ($request instanceof Request) {
            $request->attributes->set('_total_items', $output->totalItems);
            $request->attributes->set('_total_pages', $output->totalPages);
        }

        return array_map($this->presenter->toSentResource(...), $output->items);
    }
}
