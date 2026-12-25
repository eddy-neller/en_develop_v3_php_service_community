<?php

declare(strict_types=1);

namespace App\Application\Survey\UseCase\Query\DisplayListQuestion;

use App\Application\Shared\CQRS\Query\QueryInterface;

/**
 * Pas de cache, pour la même raison que `DisplayQuestionQuery` : la liste montre le total des votes.
 */
final readonly class DisplayListQuestionQuery implements QueryInterface
{
    /** Champs triables, repris de l'API en_develop_v2. */
    public const array SORT_FIELDS = ['title', 'nbAnswer', 'nbVote', 'published', 'createdAt'];

    /**
     * @param array<string, 'ASC'|'DESC'> $orderBy
     * @param bool|null                   $published          filtre appliqué à ce que le lecteur peut voir
     * @param bool                        $includeUnpublished vrai pour un administrateur : il les voit toutes
     * @param string|null                 $search             dans la question et ses réponses, sans casse ni accents obligatoires
     */
    public function __construct(
        public ?string $page = null,
        public ?string $itemsPerPage = null,
        public array $orderBy = [],
        public ?bool $published = null,
        public bool $includeUnpublished = false,
        public ?string $search = null,
    ) {
    }
}
