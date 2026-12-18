<?php

declare(strict_types=1);

namespace App\Application\Survey\UseCase\Command\UpdateQuestion;

use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Application\Survey\Port\QuestionRepositoryInterface;
use App\Application\Survey\ReadModel\QuestionItem;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Domain\Survey\Exception\QuestionNotFoundException;
use App\Domain\Survey\Exception\QuestionTitleAlreadyUsedException;
use App\Domain\Survey\Model\Question;
use App\Domain\Survey\ValueObject\AnswerDraft;
use App\Domain\Survey\ValueObject\AnswerId;
use App\Domain\Survey\ValueObject\AnswerTitle;
use App\Domain\Survey\ValueObject\QuestionId;
use App\Domain\Survey\ValueObject\QuestionTitle;

/**
 * Correction d'une question par l'administrateur. Les réponses figées après un vote sont une règle
 * de `Question::revise()` ; le repository la revérifie sous verrou au moment d'écrire
 * (`QuestionRepositoryInterface::save()`).
 */
final readonly class UpdateQuestionCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private QuestionRepositoryInterface $repository,
        private SlugGeneratorInterface $slugGenerator,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(UpdateQuestionCommand $command): QuestionItem
    {
        $questionId = QuestionId::fromString($command->questionId);
        $title = null !== $command->title ? QuestionTitle::fromString($command->title) : null;
        $slug = $title instanceof QuestionTitle ? $this->slugGenerator->generate($title->toString()) : null;
        $answers = null !== $command->answers ? $this->drafts($command->answers) : null;

        $question = $this->transactional->transactional(
            function () use ($questionId, $title, $slug, $answers, $command): Question {
                $question = $this->repository->findById($questionId);

                if (!$question instanceof Question) {
                    throw new QuestionNotFoundException();
                }

                if ($title instanceof QuestionTitle && $slug instanceof Slug && $this->repository->isTitleOrSlugTaken($title, $slug, $questionId)) {
                    throw new QuestionTitleAlreadyUsedException();
                }

                $now = $this->clock->now();

                $question->revise($title, $slug, $answers, $now);

                if (true === $command->published) {
                    $question->publish($now);
                } elseif (false === $command->published) {
                    $question->unpublish($now);
                }

                $this->repository->save($question);
                $this->eventBus->publishAll($question->releaseEvents());

                return $question;
            },
        );

        return QuestionItem::fromQuestion($question);
    }

    /**
     * Une réponse avec identifiant désigne une réponse existante ; sans identifiant, elle en reçoit
     * un neuf. Les intitulés et les identifiants reçus sont tous validés avant qu'un seul soit tiré.
     *
     * @param list<array{id: string|null, title: string}> $answers
     *
     * @return list<AnswerDraft>
     */
    private function drafts(array $answers): array
    {
        $validated = array_map(
            static fn (array $answer): array => [
                null !== $answer['id'] ? AnswerId::fromString($answer['id']) : null,
                AnswerTitle::fromString($answer['title']),
            ],
            array_values($answers),
        );

        return array_map(
            fn (array $answer): AnswerDraft => $answer[0] instanceof AnswerId
                ? AnswerDraft::existing($answer[0], $answer[1])
                : AnswerDraft::fresh($this->repository->nextAnswerIdentity(), $answer[1]),
            $validated,
        );
    }
}
