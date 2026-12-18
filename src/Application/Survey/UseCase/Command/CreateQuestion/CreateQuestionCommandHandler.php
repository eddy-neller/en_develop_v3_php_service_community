<?php

declare(strict_types=1);

namespace App\Application\Survey\UseCase\Command\CreateQuestion;

use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Application\Survey\Port\QuestionRepositoryInterface;
use App\Application\Survey\ReadModel\QuestionItem;
use App\Domain\Survey\Exception\QuestionTitleAlreadyUsedException;
use App\Domain\Survey\Model\Question;
use App\Domain\Survey\ValueObject\AnswerDraft;
use App\Domain\Survey\ValueObject\AnswerTitle;
use App\Domain\Survey\ValueObject\QuestionTitle;

/**
 * Création d'une question et de ses réponses, en une requête, par l'administrateur. Elle peut être
 * publiée d'emblée, comme dans l'API en_develop_v2 : la création et la publication restent deux
 * faits distincts.
 */
final readonly class CreateQuestionCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private QuestionRepositoryInterface $repository,
        private SlugGeneratorInterface $slugGenerator,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(CreateQuestionCommand $command): QuestionItem
    {
        // Toutes les entrées sont validées avant qu'un identifiant soit tiré.
        $title = QuestionTitle::fromString($command->title);
        $answerTitles = array_map(AnswerTitle::fromString(...), array_values($command->answers));
        $slug = $this->slugGenerator->generate($title->toString());

        $now = $this->clock->now();
        $question = Question::create(
            id: $this->repository->nextIdentity(),
            title: $title,
            slug: $slug,
            answers: array_map(
                fn (AnswerTitle $answerTitle): AnswerDraft => AnswerDraft::fresh($this->repository->nextAnswerIdentity(), $answerTitle),
                $answerTitles,
            ),
            now: $now,
        );

        if ($command->published) {
            $question->publish($now);
        }

        $this->transactional->transactional(function () use ($question): void {
            if ($this->repository->isTitleOrSlugTaken($question->getTitle(), $question->getSlug())) {
                throw new QuestionTitleAlreadyUsedException();
            }

            $this->repository->add($question);
            $this->eventBus->publishAll($question->releaseEvents());
        });

        return QuestionItem::fromQuestion($question);
    }
}
