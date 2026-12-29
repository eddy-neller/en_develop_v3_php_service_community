<?php

declare(strict_types=1);

namespace App\Presentation\Survey\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Shared\RouteRequirements;
use App\Presentation\Survey\Dto\Question\QuestionPatchInput;
use App\Presentation\Survey\Dto\Question\QuestionPostInput;
use App\Presentation\Survey\State\Question\QuestionCollectionProvider;
use App\Presentation\Survey\State\Question\QuestionDeleteProcessor;
use App\Presentation\Survey\State\Question\QuestionGetProvider;
use App\Presentation\Survey\State\Question\QuestionPatchProcessor;
use App\Presentation\Survey\State\Question\QuestionPostProcessor;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Question de sondage. Contrat repris de `/api/survey/questions` de l'API en_develop_v2, à ces
 * écarts près :
 *
 * - l'URL, sous `/api/community` ;
 * - aucun auteur : l'ancienne API exposait l'utilisateur qui avait créé la question ;
 * - une question non publiée n'existe que pour l'administrateur : l'ancienne API la montrait à
 *   quiconque connaissait son identifiant ;
 * - la liste est paginée pour tous : l'ancienne API rendait toutes les questions publiées d'un coup
 *   aux visiteurs (`itemsPerPage` monte jusqu'à 100) ;
 * - le PATCH ne remplace que les champs envoyés : l'ancien remettait `published` à `false` quand le
 *   champ manquait ;
 * - la liste se cherche (`q`) par titre ou par réponse, sans casse ni accents obligatoires ;
 * - les réponses sont figées dès le premier vote : les changer répond 409.
 *
 * Les lectures ne sont pas en cache : elles portent les votes (`DisplayQuestionQuery`).
 */
#[ApiResource(
    shortName: 'SurveyQuestion',
    operations: [
        new Get(
            uriTemplate: '/survey/questions/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            name: self::PREFIX_NAME . 'get',
            provider: QuestionGetProvider::class,
        ),
        new Patch(
            uriTemplate: '/survey/questions/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                description: '`answers` replaces the whole list: an answer with an `id` is kept, one without is added, a missing one is removed. Answers cannot change once someone has voted (409).',
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_ADMIN')",
            input: QuestionPatchInput::class,
            read: false,
            name: self::PREFIX_NAME . 'patch',
            processor: QuestionPatchProcessor::class,
        ),
        new Delete(
            uriTemplate: '/survey/questions/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_ADMIN')",
            output: false,
            read: false,
            name: self::PREFIX_NAME . 'delete',
            processor: QuestionDeleteProcessor::class,
        ),
        new GetCollection(
            uriTemplate: '/survey/questions',
            openapi: new Model\Operation(
                parameters: [
                    new Model\Parameter(
                        name: 'order',
                        in: 'query',
                        required: false,
                        schema: [
                            'type' => 'object',
                            'properties' => [
                                'title' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'nbAnswer' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'nbVote' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'published' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'createdAt' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                            ],
                        ],
                        style: 'deepObject',
                        explode: true,
                    ),
                    new Model\Parameter(
                        name: 'published',
                        in: 'query',
                        description: 'Filters what the caller may see: visitors only see published questions, administrators see all of them.',
                        required: false,
                        schema: ['type' => 'boolean'],
                    ),
                    new Model\Parameter(
                        name: 'q',
                        in: 'query',
                        description: 'Searches the question and its answers, whatever the case and with or without accents.',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                ]
            ),
            paginationClientItemsPerPage: true,
            name: self::PREFIX_NAME . 'col',
            provider: QuestionCollectionProvider::class,
        ),
        new Post(
            uriTemplate: '/survey/questions',
            openapi: new Model\Operation(
                summary: 'Creates a survey Question with its 2 to 8 answers',
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_ADMIN')",
            input: QuestionPostInput::class,
            name: self::PREFIX_NAME . 'post',
            processor: QuestionPostProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class SurveyQuestionResource
{
    private const string PREFIX_NAME = 'community-survey-questions-';

    #[Groups(['survey_question:read'])]
    public string $id;

    #[Groups(['survey_question:read'])]
    public string $title;

    #[Groups(['survey_question:read'])]
    public string $slug;

    #[Groups(['survey_question:read'])]
    public int $nbAnswer;

    #[Groups(['survey_question:read'])]
    public int $nbVote;

    /** Pour l'administrateur seulement : les autres ne reçoivent que des questions publiées. */
    #[Groups(['survey_question:read'])]
    public ?bool $published = null;

    /**
     * Dans l'ordre d'affichage.
     *
     * @var list<array{id: string, title: string, nbVote: int, ordre: int}>|null
     */
    #[Groups(['survey_question:item:read'])]
    public ?array $answers = null;

    #[Groups(['survey_question:read'])]
    public DateTimeImmutable $createdAt;

    #[Groups(['survey_question:item:read'])]
    public DateTimeImmutable $updatedAt;
}
