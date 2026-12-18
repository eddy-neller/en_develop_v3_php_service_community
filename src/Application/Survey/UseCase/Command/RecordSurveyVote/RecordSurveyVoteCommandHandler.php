<?php

declare(strict_types=1);

namespace App\Application\Survey\UseCase\Command\RecordSurveyVote;

use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Survey\Port\QuestionRepositoryInterface;
use App\Domain\Survey\Exception\AnswerNotFoundException;
use App\Domain\Survey\ValueObject\AnswerId;

/**
 * Le vote d'un visiteur pour une réponse d'une question publiée.
 *
 * Volontairement **sans agrégat ni événement**, comme les compteurs de clics : la route est
 * anonyme, et charger puis verrouiller la question à chaque vote, ou écrire une ligne d'outbox par
 * vote, ferait payer au service le prix d'un compteur. L'incrément est une seule requête atomique,
 * sans perte sous concurrence, qui ne touche que les questions publiées.
 *
 * Aucun cache à purger non plus : les lectures de Survey ne sont pas mises en cache, justement pour
 * qu'un votant voie son vote dans les résultats aussitôt (`DisplayQuestionQuery`). Un visiteur peut
 * voter plusieurs fois : seul le quota de la passerelle le freine, et le front s'en souvient.
 */
final readonly class RecordSurveyVoteCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private QuestionRepositoryInterface $repository,
    ) {
    }

    public function handle(RecordSurveyVoteCommand $command): void
    {
        if (!$this->repository->incrementVoteCount(AnswerId::fromString($command->answerId))) {
            throw new AnswerNotFoundException();
        }
    }
}
