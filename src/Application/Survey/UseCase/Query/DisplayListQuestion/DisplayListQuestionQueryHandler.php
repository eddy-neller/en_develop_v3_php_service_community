<?php

declare(strict_types=1);

namespace App\Application\Survey\UseCase\Query\DisplayListQuestion;

use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Application\Shared\ReadModel\Pagination;
use App\Application\Survey\Port\QuestionRepositoryInterface;
use App\Application\Survey\ReadModel\QuestionItem;
use App\Application\Survey\ReadModel\QuestionList;

final readonly class DisplayListQuestionQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private QuestionRepositoryInterface $repository,
    ) {
    }

    public function handle(DisplayListQuestionQuery $query): QuestionList
    {
        // Les plus récentes d'abord, comme dans l'API en_develop_v2.
        $orderBy = [] !== $query->orderBy ? $query->orderBy : ['createdAt' => 'DESC'];
        $pagination = Pagination::fromRaw($query->page, $query->itemsPerPage);

        $search = trim($query->search ?? '');

        $result = $this->repository->list(
            canSeeUnpublished: $query->includeUnpublished,
            published: $query->published,
            search: '' !== $search ? $search : null,
            orderBy: $orderBy,
            page: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );

        return new QuestionList(
            items: array_map(
                QuestionItem::fromQuestion(...),
                $result['items'],
            ),
            totalItems: $result['totalItems'],
            totalPages: $result['totalPages'],
        );
    }
}
