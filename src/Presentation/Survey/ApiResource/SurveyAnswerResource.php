<?php

declare(strict_types=1);

namespace App\Presentation\Survey\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Shared\RouteRequirements;
use App\Presentation\Survey\State\Answer\AnswerCollectionProvider;
use App\Presentation\Survey\State\Answer\AnswerVoteProcessor;
use ArrayObject;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Réponse d'une question de sondage. Contrat repris de `/api/survey/answers` de l'API
 * en_develop_v2 — les deux routes dont se sert le front —, à ces écarts près :
 *
 * - l'URL, sous `/api/community` ;
 * - la liste exige sa question (`?question=<id>`) : l'ancienne rendait toutes les réponses de
 *   toutes les questions sans elle ;
 * - `question` devient `questionId`, un identifiant, plus une IRI ;
 * - le vote répond 204 sans corps, et 404 si la question n'est pas publiée ;
 * - plus de `GET /survey/answers/{id}` : front_sf le lisait avant de voter, pour vérifier que la
 *   réponse appartenait à la question affichée ; le vote retrouve lui-même la question de la
 *   réponse.
 *
 * Le vote est anonyme et sans limite côté service : la passerelle le limite par adresse IP, le
 * front retient qu'un visiteur a voté.
 */
#[ApiResource(
    shortName: 'SurveyAnswer',
    operations: [
        new GetCollection(
            uriTemplate: '/survey/answers',
            openapi: new Model\Operation(
                parameters: [
                    new Model\Parameter(
                        name: 'order',
                        in: 'query',
                        required: false,
                        schema: [
                            'type' => 'object',
                            'properties' => [
                                'ordre' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                            ],
                        ],
                        style: 'deepObject',
                        explode: true,
                    ),
                ]
            ),
            paginationEnabled: false,
            name: self::PREFIX_NAME . 'col',
            provider: AnswerCollectionProvider::class,
            parameters: [
                'question' => new QueryParameter(
                    schema: ['type' => 'string', 'format' => 'uuid'],
                    description: 'The question whose answers are listed, in display order.',
                    required: true,
                    constraints: [new Assert\NotBlank(), new Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)],
                ),
            ],
        ),
        new Patch(
            uriTemplate: '/survey/answers/{id}/increment',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                summary: 'Counts a vote for an answer of a published survey Question',
                requestBody: new Model\RequestBody(
                    content: new ArrayObject(['application/merge-patch+json' => []]),
                    required: false,
                ),
            ),
            input: false,
            output: false,
            read: false,
            deserialize: false,
            name: self::PREFIX_NAME . 'increment',
            processor: AnswerVoteProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class SurveyAnswerResource
{
    private const string PREFIX_NAME = 'community-survey-answers-';

    #[Groups(['survey_answer:read'])]
    public string $id;

    #[Groups(['survey_answer:read'])]
    public string $title;

    #[Groups(['survey_answer:read'])]
    public int $nbVote;

    /** Rang dans la question, à partir de 0 : le nom de l'ancienne API est gardé. */
    #[Groups(['survey_answer:read'])]
    public int $ordre;

    #[Groups(['survey_answer:read'])]
    public string $questionId;
}
