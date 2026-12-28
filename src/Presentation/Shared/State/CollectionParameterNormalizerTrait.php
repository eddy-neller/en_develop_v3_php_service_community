<?php

declare(strict_types=1);

namespace App\Presentation\Shared\State;

trait CollectionParameterNormalizerTrait
{
    private function normalizePaginationParameter(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /**
     * Une valeur ou une liste : `state=asked` ou `state[]=asked&state[]=ignored`, comme le
     * `SearchFilter` d'en_develop_v2. Une valeur qui n'est pas une chaîne lisible est écartée.
     *
     * @return list<string>
     */
    private function normalizeListParameter(mixed $value): array
    {
        return array_values(array_filter(
            is_array($value) ? $value : [$value],
            fn (mixed $item): bool => null !== $this->normalizeText($item),
        ));
    }

    /**
     * `null` pour ce qui n'est pas de l'UTF-8 (`state=%FF`) : l'erreur qui citerait cette valeur ne
     * pourrait pas s'écrire en JSON.
     */
    private function normalizeText(mixed $value): ?string
    {
        return is_string($value) && mb_check_encoding($value, 'UTF-8') ? $value : null;
    }

    /**
     * @param list<string> $allowedFields
     *
     * @return array<string, 'ASC'|'DESC'>
     */
    private function normalizeOrderBy(mixed $requestedOrder, array $allowedFields): array
    {
        if (!is_array($requestedOrder)) {
            return [];
        }

        $orderBy = [];
        foreach ($allowedFields as $field) {
            $direction = $requestedOrder[$field] ?? null;
            if (!is_string($direction)) {
                continue;
            }

            $direction = strtoupper(trim($direction));
            if (!in_array($direction, ['ASC', 'DESC'], true)) {
                continue;
            }

            $orderBy[$field] = $direction;
        }

        return $orderBy;
    }
}
