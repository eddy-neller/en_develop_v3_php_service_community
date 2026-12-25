<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Survey;

use App\Domain\SharedKernel\ValueObject\Slug;
use App\Domain\Survey\Exception\QuestionNotFoundException;
use App\Domain\Survey\Exception\QuestionTitleAlreadyUsedException;
use App\Domain\Survey\Exception\SurveyAnswersFrozenException;
use App\Domain\Survey\Model\Answer;
use App\Domain\Survey\Model\Question;
use App\Domain\Survey\ValueObject\AnswerDraft;
use App\Domain\Survey\ValueObject\AnswerId;
use App\Domain\Survey\ValueObject\AnswerTitle;
use App\Domain\Survey\ValueObject\QuestionId;
use App\Domain\Survey\ValueObject\QuestionTitle;
use App\Infrastructure\Adapter\Uuid\RamseyUuidGenerator;
use App\Infrastructure\Persistence\Doctrine\Survey\AnswerEntity;
use App\Infrastructure\Persistence\Doctrine\Survey\DoctrineQuestionRepository;
use App\Infrastructure\Persistence\Doctrine\Survey\QuestionEntity;
use App\Infrastructure\Persistence\Doctrine\Survey\QuestionMapper;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineQuestionRepositoryTest extends KernelTestCase
{
    private const string FIRST_ID = '11111111-1111-4111-8111-111111111111';

    private const string SECOND_ID = '22222222-2222-4222-8222-222222222222';

    private const string THIRD_ID = '33333333-3333-4333-8333-333333333333';

    private EntityManagerInterface $em;

    private DoctrineQuestionRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        $this->em = $em;
        $this->repository = new DoctrineQuestionRepository($em, new QuestionMapper(), new RamseyUuidGenerator());
    }

    public function testNextIdentitiesDrawADifferentIdentifierEachTime(): void
    {
        $this->assertFalse($this->repository->nextIdentity()->equals($this->repository->nextIdentity()));
        $this->assertFalse($this->repository->nextAnswerIdentity()->equals($this->repository->nextAnswerIdentity()));
    }

    public function testAddedQuestionIsReadBackWithItsAnswersInOrder(): void
    {
        $this->repository->add($this->question(self::FIRST_ID, answers: ['Python', 'PHP', 'Go'], votes: [1, 0, 3]));
        $this->em->clear();

        $question = $this->repository->findById(QuestionId::fromString(self::FIRST_ID));

        $this->assertNotNull($question);
        $this->assertSame('Question 11111111', $question->getTitle()->toString());
        $this->assertSame('question-11111111', $question->getSlug()->toString());
        $this->assertTrue($question->isPublished());
        $this->assertSame([[$this->answerId(self::FIRST_ID, 0), 'Python', 1], [$this->answerId(self::FIRST_ID, 1), 'PHP', 0], [$this->answerId(self::FIRST_ID, 2), 'Go', 3]], $this->describe($question));
        $this->assertSame('2026-01-01 10:00:00', $question->getCreatedAt()->format('Y-m-d H:i:s'));
    }

    public function testFindByIdReturnsNullForAnUnknownQuestion(): void
    {
        $this->assertNull($this->repository->findById(QuestionId::fromString(self::FIRST_ID)));
    }

    public function testSaveReordersRenamesAddsAndRemovesAnswers(): void
    {
        $this->repository->add($this->question(self::FIRST_ID, answers: ['PHP', 'Python', 'Go']));
        $this->em->clear();
        $question = $this->repository->findById(QuestionId::fromString(self::FIRST_ID));
        $this->assertNotNull($question);

        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $newAnswer = '11111111-1111-4111-8111-0000000000ff';
        $question->revise(
            QuestionTitle::fromString('Votre langage ?'),
            Slug::fromString('votre-langage'),
            [
                AnswerDraft::existing(AnswerId::fromString($this->answerId(self::FIRST_ID, 2)), AnswerTitle::fromString('Golang')),
                AnswerDraft::fresh(AnswerId::fromString($newAnswer), AnswerTitle::fromString('Rust')),
                AnswerDraft::existing(AnswerId::fromString($this->answerId(self::FIRST_ID, 0)), AnswerTitle::fromString('PHP')),
            ],
            $now,
        );

        $this->repository->save($question);
        $this->em->clear();

        $reloaded = $this->repository->findById(QuestionId::fromString(self::FIRST_ID));
        $this->assertNotNull($reloaded);
        $this->assertSame('Votre langage ?', $reloaded->getTitle()->toString());
        $this->assertSame([[$this->answerId(self::FIRST_ID, 2), 'Golang', 0], [$newAnswer, 'Rust', 0], [$this->answerId(self::FIRST_ID, 0), 'PHP', 0]], $this->describe($reloaded));
        $this->assertSame('2026-02-01 10:00:00', $reloaded->getUpdatedAt()->format('Y-m-d H:i:s'));
        $this->assertSame(3, $this->storedAnswerCount(), 'The removed answer must be deleted, not orphaned.');
    }

    /**
     * `save()` ne réécrit jamais les votes : un vote compté entre la lecture de l'agrégat et son
     * enregistrement n'est pas perdu.
     */
    public function testSaveKeepsTheVotesCountedSinceTheQuestionWasRead(): void
    {
        $this->repository->add($this->question(self::FIRST_ID, votes: [2, 0]));
        $this->em->clear();
        $question = $this->repository->findById(QuestionId::fromString(self::FIRST_ID));
        $this->assertNotNull($question);
        $this->assertTrue($this->repository->incrementVoteCount(AnswerId::fromString($this->answerId(self::FIRST_ID, 1))));

        $question->revise(QuestionTitle::fromString('Votre langage ?'), Slug::fromString('votre-langage'), null, new DateTimeImmutable('2026-02-01 10:00:00'));
        $question->unpublish(new DateTimeImmutable('2026-02-01 10:00:00'));

        $this->repository->save($question);
        $this->em->clear();

        $reloaded = $this->repository->findById(QuestionId::fromString(self::FIRST_ID));
        $this->assertNotNull($reloaded);
        $this->assertFalse($reloaded->isPublished());
        $this->assertSame([2, 1], array_map(static fn (Answer $answer): int => $answer->getVoteCount(), $reloaded->getAnswers()));
    }

    /**
     * L'agrégat a lu une question sans vote et accepte de changer ses réponses ; un vote est arrivé
     * entre-temps. Le repository relit les votes sous verrou et refuse, plutôt que de supprimer la
     * réponse votée.
     */
    public function testSaveRefusesToChangeAnswersVotedSinceTheQuestionWasRead(): void
    {
        $this->repository->add($this->question(self::FIRST_ID));
        $this->em->clear();
        $question = $this->repository->findById(QuestionId::fromString(self::FIRST_ID));
        $this->assertNotNull($question);
        $this->assertTrue($this->repository->incrementVoteCount(AnswerId::fromString($this->answerId(self::FIRST_ID, 0))));

        $question->revise(null, null, [
            AnswerDraft::existing(AnswerId::fromString($this->answerId(self::FIRST_ID, 1)), AnswerTitle::fromString('Python')),
            AnswerDraft::fresh(AnswerId::fromString('11111111-1111-4111-8111-0000000000ff'), AnswerTitle::fromString('Rust')),
        ], new DateTimeImmutable());

        try {
            $this->repository->save($question);
            $this->fail('A voted answer must not be removed.');
        } catch (SurveyAnswersFrozenException) {
            $this->em->clear();
        }

        $reloaded = $this->repository->findById(QuestionId::fromString(self::FIRST_ID));
        $this->assertNotNull($reloaded);
        $this->assertSame([[$this->answerId(self::FIRST_ID, 0), 'PHP', 1], [$this->answerId(self::FIRST_ID, 1), 'Python', 0]], $this->describe($reloaded));
    }

    public function testSaveThrowsForAQuestionThatIsNotStored(): void
    {
        $this->expectException(QuestionNotFoundException::class);

        $this->repository->save($this->question(self::FIRST_ID));
    }

    public function testDeleteRemovesTheQuestionAndItsAnswers(): void
    {
        $this->repository->add($this->question(self::FIRST_ID));
        $this->repository->add($this->question(self::SECOND_ID));

        $this->repository->delete($this->question(self::FIRST_ID));

        $this->em->clear();

        $this->assertNull($this->repository->findById(QuestionId::fromString(self::FIRST_ID)));
        $this->assertNotNull($this->repository->findById(QuestionId::fromString(self::SECOND_ID)));
        $this->assertSame(2, $this->storedAnswerCount());
    }

    public function testDeleteIgnoresAQuestionThatIsNotStored(): void
    {
        $this->repository->delete($this->question(self::FIRST_ID));

        $this->assertSame(0, $this->storedAnswerCount());
    }

    public function testIncrementVoteCountOnlyCountsAnswersOfPublishedQuestions(): void
    {
        $this->repository->add($this->question(self::FIRST_ID));
        $this->repository->add($this->question(self::SECOND_ID, published: false));

        $this->assertTrue($this->repository->incrementVoteCount(AnswerId::fromString($this->answerId(self::FIRST_ID, 1))));
        $this->assertTrue($this->repository->incrementVoteCount(AnswerId::fromString($this->answerId(self::FIRST_ID, 1))));
        $this->assertFalse($this->repository->incrementVoteCount(AnswerId::fromString($this->answerId(self::SECOND_ID, 0))));
        $this->assertFalse($this->repository->incrementVoteCount(AnswerId::fromString($this->answerId(self::THIRD_ID, 0))));
        $this->em->clear();

        $this->assertSame(2, $this->repository->findById(QuestionId::fromString(self::FIRST_ID))?->getVoteCount());
        $this->assertSame(0, $this->repository->findById(QuestionId::fromString(self::SECOND_ID))?->getVoteCount());
    }

    public function testIsTitleOrSlugTakenChecksBothAndIgnoresTheQuestionItself(): void
    {
        $this->repository->add($this->question(self::FIRST_ID));

        $this->assertTrue($this->repository->isTitleOrSlugTaken(QuestionTitle::fromString('Question 11111111'), Slug::fromString('other')));
        $this->assertTrue($this->repository->isTitleOrSlugTaken(QuestionTitle::fromString('Other'), Slug::fromString('question-11111111')));
        $this->assertFalse($this->repository->isTitleOrSlugTaken(QuestionTitle::fromString('Other'), Slug::fromString('other')));
        $this->assertFalse($this->repository->isTitleOrSlugTaken(
            QuestionTitle::fromString('Question 11111111'),
            Slug::fromString('question-11111111'),
            QuestionId::fromString(self::FIRST_ID),
        ));
    }

    /**
     * Deux créations qui ont passé ensemble le contrôle du cas d'usage : la contrainte unique
     * répond le même 409 que lui.
     */
    public function testTheUniqueConstraintBecomesADomainConflict(): void
    {
        $this->repository->add($this->question(self::FIRST_ID));

        $this->expectException(QuestionTitleAlreadyUsedException::class);

        $this->repository->add($this->question(self::SECOND_ID, title: 'Question 11111111'));
    }

    /**
     * @return iterable<string, array{bool, bool|null, list<string>}>
     */
    public static function provideReaders(): iterable
    {
        yield 'visitor' => [false, null, ['Published']];
        yield 'visitor asking for unpublished ones' => [false, false, []];
        yield 'administrator' => [true, null, ['Pending', 'Published']];
        yield 'administrator asking for unpublished ones' => [true, false, ['Pending']];
        yield 'administrator asking for published ones' => [true, true, ['Published']];
    }

    /**
     * La même règle que `Question::isVisibleTo()`, traduite en requête : total compris.
     *
     * @param list<string> $expectedTitles
     */
    #[DataProvider('provideReaders')]
    public function testListShowsEachReaderWhatItMaySee(bool $canSeeUnpublished, ?bool $published, array $expectedTitles): void
    {
        $this->repository->add($this->question(self::FIRST_ID, title: 'Published'));
        $this->repository->add($this->question(self::SECOND_ID, published: false, title: 'Pending'));

        $result = $this->repository->list($canSeeUnpublished, $published, null, ['title' => 'ASC'], 1, 10);

        $this->assertSame($expectedTitles, array_map(static fn (Question $question): string => $question->getTitle()->toString(), $result['items']));
        $this->assertSame(count($expectedTitles), $result['totalItems']);
    }

    /**
     * @param list<string> $expectedIds
     */
    #[DataProvider('provideSearches')]
    public function testListSearchesTheQuestionAndItsAnswers(string $search, array $expectedIds): void
    {
        $this->repository->add($this->question(self::FIRST_ID, title: 'Café 100% Crème ?', slug: 'cafe-creme'));
        $this->repository->add($this->question(self::SECOND_ID, title: 'Langage', answers: ['Rubis', 'Rubis étoilé']));
        $this->repository->add($this->question(self::THIRD_ID, published: false, title: 'Cafe en attente'));

        $result = $this->repository->list(false, null, $search, ['title' => 'ASC'], 1, 10);

        $this->assertSame($expectedIds, $this->ids($result['items']));
        $this->assertSame(count($expectedIds), $result['totalItems']);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideSearches(): iterable
    {
        yield 'without the accents, published only' => ['CAFE', [self::FIRST_ID]];
        yield 'with an accent the title lacks' => ['langàge', [self::SECOND_ID]];
        yield 'a percent sign is a character' => ['0% c', [self::FIRST_ID]];
        yield 'in two answers, found once' => ['RUBIS', [self::SECOND_ID]];
        yield 'in an answer, published only' => ['python', [self::FIRST_ID]];
        yield 'nothing found' => ['l%e', []];
    }

    public function testListPaginatesWithATotalOrderAndLoadsTheAnswers(): void
    {
        foreach ([self::THIRD_ID, self::FIRST_ID, self::SECOND_ID] as $id) {
            $this->repository->add($this->question($id));
        }
        $this->em->clear();

        $firstPage = $this->repository->list(false, null, null, ['published' => 'DESC'], 1, 2);
        $secondPage = $this->repository->list(false, null, null, ['published' => 'DESC'], 2, 2);

        $this->assertSame(3, $firstPage['totalItems']);
        $this->assertSame(2, $firstPage['totalPages']);
        $this->assertSame([self::FIRST_ID, self::SECOND_ID], $this->ids($firstPage['items']));
        $this->assertSame([self::THIRD_ID], $this->ids($secondPage['items']));
        $this->assertSame(['PHP', 'Python'], array_map(static fn (Answer $answer): string => $answer->getTitle()->toString(), $firstPage['items'][0]->getAnswers()));
    }

    public function testListReturnsAnEmptyPageBeyondTheLastOne(): void
    {
        $this->repository->add($this->question(self::FIRST_ID));

        $result = $this->repository->list(false, null, null, [], 3, 10);

        $this->assertSame([], $result['items']);
        $this->assertSame(1, $result['totalItems']);
    }

    public function testListOrdersByComputedVoteAndAnswerCounts(): void
    {
        $this->repository->add($this->question(self::FIRST_ID, answers: ['PHP', 'Python', 'Go'], votes: [1, 0, 0]));
        $this->repository->add($this->question(self::SECOND_ID, votes: [2, 3]));
        $this->repository->add($this->question(self::THIRD_ID, answers: ['PHP', 'Python', 'Go', 'Rust']));

        $this->assertSame([self::SECOND_ID, self::FIRST_ID, self::THIRD_ID], $this->ids($this->repository->list(false, null, null, ['nbVote' => 'DESC'], 1, 10)['items']));
        $this->assertSame([self::SECOND_ID, self::FIRST_ID, self::THIRD_ID], $this->ids($this->repository->list(false, null, null, ['nbAnswer' => 'ASC'], 1, 10)['items']));
    }

    /**
     * Un aller-retour de mapping sans changement métier ne doit rien rendre sale, ni la question ni
     * ses réponses (`src/Infrastructure/AGENTS.md`, « Champs immuables »).
     */
    public function testMappingRoundTripLeavesAnEmptyChangeset(): void
    {
        $this->repository->add($this->question(self::FIRST_ID, votes: [4, 1]));
        $this->em->clear();
        $entity = $this->em->find(QuestionEntity::class, self::FIRST_ID);
        $this->assertInstanceOf(QuestionEntity::class, $entity);

        $mapper = new QuestionMapper();
        $this->assertFalse($mapper->answersDiffer($mapper->toDomain($entity), $entity));
        $mapper->toDoctrine($mapper->toDomain($entity), $entity);

        $unitOfWork = $this->em->getUnitOfWork();
        $unitOfWork->computeChangeSets();

        $this->assertSame([], $unitOfWork->getEntityChangeSet($entity));
        foreach ($entity->getAnswers() as $answer) {
            $this->assertSame($entity, $answer->getQuestion());
            $this->assertSame([], $unitOfWork->getEntityChangeSet($answer));
        }
    }

    private function storedAnswerCount(): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(a.id)')
            ->from(AnswerEntity::class, 'a')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Les réponses d'une question reprennent le début de son identifiant : uniques d'une question à
     * l'autre, et retrouvables par leur rang.
     */
    private function answerId(string $questionId, int $position): string
    {
        return substr($questionId, 0, 24) . sprintf('%012d', $position);
    }

    /**
     * @param list<string> $answers
     * @param list<int>    $votes   par réponse, 0 si absent
     */
    private function question(
        string $id,
        bool $published = true,
        ?string $title = null,
        array $answers = ['PHP', 'Python'],
        array $votes = [],
        ?string $slug = null,
    ): Question {
        $title ??= 'Question ' . substr($id, 0, 8);
        $createdAt = new DateTimeImmutable('2026-01-01 10:00:00');

        $answerModels = [];
        foreach ($answers as $position => $answerTitle) {
            $answerModels[] = Answer::reconstitute(
                AnswerId::fromString($this->answerId($id, $position)),
                AnswerTitle::fromString($answerTitle),
                $votes[$position] ?? 0,
            );
        }

        return Question::reconstitute(
            id: QuestionId::fromString($id),
            title: QuestionTitle::fromString($title),
            slug: Slug::fromString($slug ?? strtolower(str_replace(' ', '-', $title))),
            published: $published,
            answers: $answerModels,
            createdAt: $createdAt,
            updatedAt: $createdAt,
        );
    }

    /**
     * @param list<Question> $questions
     *
     * @return list<string>
     */
    private function ids(array $questions): array
    {
        return array_map(static fn (Question $question): string => $question->getId()->toString(), $questions);
    }

    /**
     * @return list<array{string, string, int}>
     */
    private function describe(Question $question): array
    {
        return array_map(
            static fn (Answer $answer): array => [$answer->getId()->toString(), $answer->getTitle()->toString(), $answer->getVoteCount()],
            $question->getAnswers(),
        );
    }
}
