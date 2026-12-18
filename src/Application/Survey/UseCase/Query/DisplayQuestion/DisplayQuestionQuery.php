<?php

declare(strict_types=1);

namespace App\Application\Survey\UseCase\Query\DisplayQuestion;

use App\Application\Shared\CQRS\Query\QueryInterface;

/**
 * **Pas de cache**, à la différence des autres contextes : la question porte les votes de ses
 * réponses, qui sont ce qu'un sondage affiche. En cache, un votant ne verrait pas son vote pendant
 * le TTL ; et purger à chaque vote anonyme laisserait n'importe qui vider le cache. Le volume est
 * petit, la requête suffit.
 */
final readonly class DisplayQuestionQuery implements QueryInterface
{
    /**
     * @param bool $includeUnpublished vrai pour un administrateur : il voit aussi les questions non publiées
     */
    public function __construct(
        public string $questionId,
        public bool $includeUnpublished = false,
    ) {
    }
}
