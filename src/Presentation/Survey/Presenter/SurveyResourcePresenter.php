<?php

declare(strict_types=1);

namespace App\Presentation\Survey\Presenter;

use App\Application\Survey\ReadModel\AnswerItem;
use App\Application\Survey\ReadModel\QuestionItem;
use App\Presentation\Survey\ApiResource\SurveyAnswerResource;
use App\Presentation\Survey\ApiResource\SurveyQuestionResource;
use App\Presentation\Survey\Security\SurveyReader;

/**
 * Remet les noms de champs de l'API en_develop_v2 (`nbVote`, `ordre`) et décide des champs réservés :
 * un champ laissé à `null` n'apparaît pas dans la réponse. `published` n'est montré qu'à
 * l'administrateur.
 */
final readonly class SurveyResourcePresenter
{
    public function __construct(
        private SurveyReader $reader,
    ) {
    }

    public function toQuestionResource(QuestionItem $question): SurveyQuestionResource
    {
        $resource = new SurveyQuestionResource();

        $resource->id = $question->id;
        $resource->title = $question->title;
        $resource->slug = $question->slug;
        $resource->nbAnswer = count($question->answers);
        $resource->nbVote = $question->voteCount;
        $resource->answers = array_map(
            static fn (AnswerItem $answer): array => [
                'id' => $answer->id,
                'title' => $answer->title,
                'nbVote' => $answer->voteCount,
                'ordre' => $answer->position,
            ],
            $question->answers,
        );
        $resource->createdAt = $question->createdAt;
        $resource->updatedAt = $question->updatedAt;

        if ($this->reader->isAdministrator()) {
            $resource->published = $question->published;
        }

        return $resource;
    }

    /**
     * @return list<SurveyAnswerResource> dans l'ordre d'affichage
     */
    public function toAnswerResources(QuestionItem $question): array
    {
        return array_map(
            static function (AnswerItem $answer) use ($question): SurveyAnswerResource {
                $resource = new SurveyAnswerResource();
                $resource->id = $answer->id;
                $resource->title = $answer->title;
                $resource->nbVote = $answer->voteCount;
                $resource->ordre = $answer->position;
                $resource->questionId = $question->id;

                return $resource;
            },
            $question->answers,
        );
    }
}
