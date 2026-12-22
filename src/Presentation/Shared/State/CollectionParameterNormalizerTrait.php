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
     * `SearchFilter` d'en_develop_v2. Une valeur qui n'est pas une chaîne est écartée.
     *
     * @return list<string>
     */
    private function normalizeListParameter(mixed $value): array
    {
        if (is_string($value)) {
            return [$value];
        }

        if (!is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, is_string(...)));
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
