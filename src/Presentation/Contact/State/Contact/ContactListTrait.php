<?php

declare(strict_types=1);

namespace App\Presentation\Contact\State\Contact;

use App\Application\Contact\UseCase\Query\DisplayListContact\DisplayListContactQuery;
use App\Presentation\Contact\ApiResource\ContactResource;
use App\Presentation\Shared\State\CollectionParameterNormalizerTrait;
use Symfony\Component\HttpFoundation\Request;

/**
 * Ce que partagent les trois listes du carnet : une seule query, qui ne diffère que par la boîte
 * (`DisplayListContactQuery::BOX_*`). Un état inconnu dans `state` est refusé par le cas d'usage (422).
 *
 * La classe qui l'emploie porte `$queryBus`, `$presenter` et `$currentMember`.
 */
trait ContactListTrait
{
    use CollectionParameterNormalizerTrait;

    /**
     * @param array<string, mixed> $context
     *
     * @return list<ContactResource>
     */
    private function listBox(string $box, array $context): array
    {
        $filters = $context['filters'] ?? [];
        if (!is_array($filters)) {
            $filters = [];
        }

        $output = $this->queryBus->dispatch(new DisplayListContactQuery(
            memberId: $this->currentMember->userAccountId(),
            box: $box,
            states: $this->normalizeStates($filters['state'] ?? null),
            page: $this->normalizePaginationParameter($filters['page'] ?? null),
            itemsPerPage: $this->normalizePaginationParameter($filters['itemsPerPage'] ?? null),
        ));

        $request = $context['request'] ?? null;
        if ($request instanceof Request) {
            $request->attributes->set('_total_items', $output->totalItems);
            $request->attributes->set('_total_pages', $output->totalPages);
        }

        return array_map($this->presenter->toResource(...), $output->items);
    }

    /**
     * `state=asked` ou `state[]=asked&state[]=ignored`, comme le `SearchFilter` d'en_develop_v2. Une
     * valeur qui n'est pas une chaîne est écartée.
     *
     * @return list<string>
     */
    private function normalizeStates(mixed $state): array
    {
        if (is_string($state)) {
            return [$state];
        }

        if (!is_array($state)) {
            return [];
        }

        return array_values(array_filter($state, is_string(...)));
    }
}
