<?php

declare(strict_types=1);

namespace App\Presentation\Mailbox\State\ReceivedMessage;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Mailbox\UseCase\Query\DisplayListReceivedMessage\DisplayListReceivedMessageQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Mailbox\ApiResource\MailboxReceivedMessageResource;
use App\Presentation\Mailbox\Presenter\MailboxResourcePresenter;
use App\Presentation\Mailbox\Security\CurrentMember;
use App\Presentation\Shared\State\CollectionParameterNormalizerTrait;
use Symfony\Component\HttpFoundation\Request;

/**
 * La boîte du membre connecté. Un état inconnu dans `state` est refusé par le cas d'usage (422).
 */
final readonly class ReceivedMessageCollectionProvider implements ProviderInterface
{
    use CollectionParameterNormalizerTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private MailboxResourcePresenter $presenter,
        private CurrentMember $currentMember,
    ) {
    }

    /**
     * @return list<MailboxReceivedMessageResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $filters = $context['filters'] ?? [];

        if (!is_array($filters)) {
            $filters = [];
        }

        $state = $filters['state'] ?? null;

        $output = $this->queryBus->dispatch(new DisplayListReceivedMessageQuery(
            memberId: $this->currentMember->userAccountId(),
            state: is_string($state) ? $state : null,
            page: $this->normalizePaginationParameter($filters['page'] ?? null),
            itemsPerPage: $this->normalizePaginationParameter($filters['itemsPerPage'] ?? null),
        ));

        $request = $context['request'] ?? null;

        if ($request instanceof Request) {
            $request->attributes->set('_total_items', $output->totalItems);
            $request->attributes->set('_total_pages', $output->totalPages);
        }

        return array_map($this->presenter->toReceivedResource(...), $output->items);
    }
}
