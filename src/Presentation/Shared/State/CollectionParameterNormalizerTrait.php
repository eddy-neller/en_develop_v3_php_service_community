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
     * `SearchFilter` d'en_develop_v2. Une valeur vide, ou qui n'est pas une chaîne lisible, est écartée.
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
     * pourrait pas s'écrire en JSON. `null` aussi pour une valeur vide (`state=`), qui revient à ne pas
     * filtrer, comme pour `normalizeFlag()`.
     */
    private function normalizeText(mixed $value): ?string
    {
        return is_string($value) && mb_check_encoding($value, 'UTF-8') && '' !== trim($value) ? $value : null;
    }

    /**
     * `true`/`false`/`1`/`0` ; toute autre valeur revient à ne pas filtrer. Une valeur vide aussi
     * (`published=`), que `filter_var` lirait comme `false`.
     */
    private function normalizeFlag(mixed $value): ?bool
    {
        if (!is_string($value) || '' === trim($value)) {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }

    /**
     * Dans l'ordre de la requête : le premier champ trie, les suivants départagent les ex aequo.
     *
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
        foreach ($requestedOrder as $field => $direction) {
            if (!in_array($field, $allowedFields, true) || !is_string($direction)) {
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
