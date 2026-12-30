<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Survey;

use App\Application\Shared\Port\TransactionalInterface;
use App\Application\Survey\Port\QuestionRepositoryInterface;
use App\Tests\Presentation\Api\BaseTest;
use DateTimeImmutable;
use DateTimeInterface;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;

/**
 * Contrat de `/api/survey/questions` et `/api/survey/answers` de l'API en_develop_v2, aux écarts
 * près que décrivent `SurveyQuestionResource` et `SurveyAnswerResource`.
 */
final class SurveyTest extends BaseTest
{
    protected const string URL_API_OPE = self::URL_API . 'community/survey/questions';

    private const string ANSWERS = self::URL_API . 'community/survey/answers';

    private const string ITEM = self::URL_API_OPE . '/' . SurveyTestDataSeeder::ANCHOR_ID;

    private const string UNVOTED_ITEM = self::URL_API_OPE . '/' . SurveyTestDataSeeder::UNVOTED_ID;

    private const string PENDING_ITEM = self::URL_API_OPE . '/' . SurveyTestDataSeeder::PENDING_ID;

    private const string UNKNOWN_ITEM = self::URL_API_OPE . '/550e8400-e29b-41d4-a716-446655440099';

    private const string INVALID_ITEM = self::URL_API_OPE . '/invalid-uuid';

    private const string UNKNOWN_ID = '550e8400-e29b-41d4-a716-446655440099';

    private const string MERGE_PATCH = 'application/merge-patch+json';

    private const array ADMIN = ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN']];

    private const array COLLECTION_SERIALIZATION = [
        'hasKey' => ['id', 'title', 'slug', 'nbAnswer', 'nbVote', 'createdAt'],
        'hasNotKey' => ['published', 'answers', 'updatedAt', 'user', 'userAccountId'],
    ];

    private const array ITEM_SERIALIZATION = [
        'hasKey' => ['id', 'title', 'slug', 'nbAnswer', 'nbVote', 'answers', 'createdAt', 'updatedAt'],
        'hasNotKey' => ['published', 'user', 'userAccountId'],
    ];

    private const array PAYLOAD = [
        'title' => 'Votre langage préféré ?',
        'answers' => [['title' => 'PHP'], ['title' => 'Python']],
    ];

    protected function seedTestData(): void
    {
        $container = self::getContainer();
        $questions = $container->get(QuestionRepositoryInterface::class);
        $transactional = $container->get(TransactionalInterface::class);

        if (!$questions instanceof QuestionRepositoryInterface || !$transactional instanceof TransactionalInterface) {
            throw new RuntimeException('Survey test data services not found.');
        }

        new SurveyTestDataSeeder($questions, $transactional)->seed();
        $this->getManager()->clear();
    }

    public static function provideColQuestion(): Generator
    {
        $assertions = [BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::COLLECTION_SERIALIZATION];

        yield 'Normal' => [[], $assertions];

        yield 'Pagin' => [
            ['query' => self::generateQuery(['page' => 2, 'ipp' => self::PAGIN_IPP])],
            $assertions,
        ];
    }

    #[DataProvider('provideColQuestion')]
    public function testColQuestion(array $options, array $asserts): void
    {
        $this->testSuccess(Request::METHOD_GET, self::URL_API_OPE, $options, Response::HTTP_OK, $asserts);
    }

    public static function provideReaders(): Generator
    {
        $published = ['Question 3', 'Question 2', 'Question 1'];

        yield 'Visitor' => [null, [], $published];
        yield 'Visitor asking for unpublished ones' => [null, ['published' => 'false'], []];
        yield 'Member' => ['user_member', [], $published];
        yield 'Moderator' => ['user_moder', [], $published];
        yield 'Administrator' => ['user_admin', [], [SurveyTestDataSeeder::PENDING_TITLE, ...$published]];
        yield 'Visitor searching for an answer' => [null, ['q' => 'SOIR'], ['Question 3']];
        yield 'Visitor searching for an answer of an unpublished one' => [null, ['q' => 'rouge'], []];
        yield 'Visitor searching for an unpublished one' => [null, ['q' => SurveyTestDataSeeder::PENDING_TITLE], []];
        yield 'Administrator searching for an unpublished one' => ['user_admin', ['q' => strtoupper(SurveyTestDataSeeder::PENDING_TITLE)], [SurveyTestDataSeeder::PENDING_TITLE]];
        yield 'Administrator asking for unpublished ones' => ['user_admin', ['published' => 'false'], [SurveyTestDataSeeder::PENDING_TITLE]];
    }

    /**
     * Les plus récentes d'abord. Le total suit ce que le lecteur voit : il ne trahit pas les
     * questions non publiées.
     *
     * @param list<string> $expectedTitles
     */
    #[DataProvider('provideReaders')]
    public function testColQuestionShowsEachReaderWhatItMaySee(?string $username, array $query, array $expectedTitles): void
    {
        $response = $this->request(Request::METHOD_GET, self::URL_API_OPE, ['query' => $query] + $this->as($username));

        self::assertNotNull($response);
        self::assertSame($expectedTitles, array_column($response->toArray(), 'title'));
        self::assertSame((string) count($expectedTitles), $response->getHeaders()['x-total-count'][0]);
    }

    public function testColQuestionShowsThePublicationToTheAdministratorOnly(): void
    {
        $response = $this->request(Request::METHOD_GET, self::URL_API_OPE, $this->as('user_admin'));

        self::assertNotNull($response);
        self::assertSame([false, true, true, true], array_column($response->toArray(), 'published'));
    }

    public function testColQuestionCanBeSortedByVotes(): void
    {
        $response = $this->request(Request::METHOD_GET, self::URL_API_OPE, [
            'query' => ['order' => ['nbVote' => 'desc', 'title' => 'asc']],
        ]);

        self::assertNotNull($response);
        $items = $response->toArray();
        self::assertSame(['Question 1', 'Question 2', 'Question 3'], array_column($items, 'title'));
        self::assertSame([8, 0, 0], array_column($items, 'nbVote'));
        self::assertSame([3, 2, 2], array_column($items, 'nbAnswer'));
    }

    public function testGetQuestionShowsItsAnswersInOrderWithTheirVotes(): void
    {
        $this->testSuccess(Request::METHOD_GET, self::ITEM, [], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::ITEM_SERIALIZATION,
            BaseTest::ASSERTION_TYPE['EQUAL'] => [
                'id' => SurveyTestDataSeeder::ANCHOR_ID,
                'title' => SurveyTestDataSeeder::ANCHOR_TITLE,
                'slug' => 'question-1',
                'nbAnswer' => 3,
                'nbVote' => 8,
                'answers' => [
                    ['id' => SurveyTestDataSeeder::ANCHOR_PHP, 'title' => 'PHP', 'nbVote' => 5, 'ordre' => 0],
                    ['id' => SurveyTestDataSeeder::ANCHOR_PYTHON, 'title' => 'Python', 'nbVote' => 3, 'ordre' => 1],
                    ['id' => SurveyTestDataSeeder::ANCHOR_GO, 'title' => 'Go', 'nbVote' => 0, 'ordre' => 2],
                ],
            ],
        ]);
    }

    public function testGetUnpublishedQuestionAsTheAdministrator(): void
    {
        $this->testSuccess(Request::METHOD_GET, self::PENDING_ITEM, self::ADMIN, Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['EQUAL'] => ['title' => SurveyTestDataSeeder::PENDING_TITLE, 'published' => false],
        ]);
    }

    public static function provideStrangersToTheUnpublishedQuestion(): Generator
    {
        yield 'Visitor' => [[]];
        yield 'Member' => [['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER']]];
        yield 'Moderator' => [['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MODER']]];
    }

    /**
     * L'ancienne API la montrait à quiconque connaissait son identifiant.
     */
    #[DataProvider('provideStrangersToTheUnpublishedQuestion')]
    public function testUnpublishedQuestionDoesNotExistForTheOthers(array $options): void
    {
        $this->assertNotFound(Request::METHOD_GET, self::PENDING_ITEM, $options);
        $this->assertNotFound(Request::METHOD_GET, self::ANSWERS . '?question=' . SurveyTestDataSeeder::PENDING_ID, $options);
    }

    public function testPostQuestionCreatesItUnpublishedWithItsAnswers(): void
    {
        $result = $this->testSuccess(Request::METHOD_POST, self::URL_API_OPE, self::ADMIN + ['json' => self::PAYLOAD], Response::HTTP_CREATED, [
            BaseTest::ASSERTION_TYPE['EQUAL'] => [
                'title' => 'Votre langage préféré ?',
                'slug' => 'votre-langage-prefere',
                'nbAnswer' => 2,
                'nbVote' => 0,
                'published' => false,
            ],
        ]);

        self::assertIsString($result['id'] ?? null);
        self::assertSame(['PHP', 'Python'], array_column($result['answers'] ?? [], 'title'));
        self::assertSame([0, 1], array_column($result['answers'] ?? [], 'ordre'));
        $item = self::URL_API_OPE . '/' . $result['id'];
        self::assertResponseHeaderSame('Location', $item);
        $this->assertNotFound(Request::METHOD_GET, $item, []);
    }

    public function testPostQuestionCanPublishAtOnce(): void
    {
        $result = $this->testSuccess(Request::METHOD_POST, self::URL_API_OPE, self::ADMIN + [
            'json' => ['published' => true] + self::PAYLOAD,
        ], Response::HTTP_CREATED, [
            BaseTest::ASSERTION_TYPE['EQUAL'] => ['published' => true],
        ]);

        self::assertIsString($result['id'] ?? null);
        $this->testSuccess(Request::METHOD_GET, self::URL_API_OPE . '/' . $result['id'], [], Response::HTTP_OK);
    }

    public static function providePostQuestionException(): Generator
    {
        $admin = self::ADMIN;
        $invalid = Response::HTTP_UNPROCESSABLE_ENTITY;

        yield 'No token' => [['json' => self::PAYLOAD], Response::HTTP_UNAUTHORIZED, null];
        yield 'Member' => [['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER'], 'json' => self::PAYLOAD], Response::HTTP_FORBIDDEN, null];
        yield 'Empty' => [$admin + ['json' => []], $invalid, 'title: This value should not be blank.'];
        yield 'Title too short' => [$admin + ['json' => ['title' => 'Q'] + self::PAYLOAD], $invalid, 'title: The title must be at least 2 characters long.'];
        yield 'Title too short, in French' => [
            $admin + ['headers' => ['Accept-Language' => 'fr'], 'json' => ['title' => 'Q'] + self::PAYLOAD],
            $invalid,
            'title: Le titre doit contenir au moins 2 caractères.',
        ];
        yield 'One answer, in French' => [
            $admin + ['headers' => ['Accept-Language' => 'fr'], 'json' => ['answers' => [['title' => 'PHP']]] + self::PAYLOAD],
            $invalid,
            'answers: Une question doit avoir au moins 2 réponses.',
        ];
        yield 'One answer' => [
            $admin + ['json' => ['answers' => [['title' => 'PHP']]] + self::PAYLOAD],
            $invalid,
            'answers: A question must have at least 2 answers.',
        ];
        yield 'Nine answers' => [
            $admin + ['json' => ['answers' => array_map(static fn (int $i): array => ['title' => 'Réponse ' . $i], range(1, 9))] + self::PAYLOAD],
            $invalid,
            'answers: A question cannot have more than 8 answers.',
        ];
        yield 'Answer too short' => [
            $admin + ['json' => ['answers' => [['title' => 'PHP'], ['title' => 'P']]] + self::PAYLOAD],
            $invalid,
            'answers[1][title]: The answer must be at least 2 characters long.',
        ];
        yield 'Answer with an unexpected field' => [
            $admin + ['json' => ['answers' => [['title' => 'PHP', 'nbVote' => 99], ['title' => 'Python']]] + self::PAYLOAD],
            $invalid,
            'answers[0][nbVote]: This field was not expected.',
        ];
        yield 'Same answer twice, whatever the case' => [
            $admin + ['json' => ['answers' => [['title' => 'PHP'], ['title' => 'php']]] + self::PAYLOAD],
            $invalid,
            'Two answers of a question cannot have the same title.',
        ];
        yield 'Title already used' => [
            $admin + ['json' => ['title' => SurveyTestDataSeeder::ANCHOR_TITLE] + self::PAYLOAD],
            Response::HTTP_CONFLICT,
            'A survey question already has this title.',
        ];
        yield 'Answers is not a list' => [$admin + ['json' => ['answers' => 'PHP'] + self::PAYLOAD], Response::HTTP_BAD_REQUEST, null];
    }

    #[DataProvider('providePostQuestionException')]
    public function testPostQuestionException(array $options, int $code, ?string $message): void
    {
        $this->testException(Request::METHOD_POST, self::URL_API_OPE, $options, [
            'class' => ClientExceptionInterface::class,
            'code' => $code,
            'message' => $message,
        ]);
    }

    /**
     * Sans vote, les réponses se réordonnent, se renomment, s'ajoutent et se retirent d'un coup.
     */
    public function testPatchQuestionReplacesTheAnswersBeforeAnyVote(): void
    {
        $result = $this->testSuccess(Request::METHOD_PATCH, self::UNVOTED_ITEM, $this->patch([
            'title' => 'Êtes-vous satisfait ?',
            'answers' => [
                ['id' => SurveyTestDataSeeder::UNVOTED_NO, 'title' => 'Non merci'],
                ['title' => 'Sans avis'],
            ],
        ]), Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['EQUAL'] => [
                'title' => 'Êtes-vous satisfait ?',
                'slug' => 'etes-vous-satisfait',
                'nbAnswer' => 2,
                'published' => true,
            ],
        ]);

        $answers = $result['answers'] ?? [];
        self::assertSame(['Non merci', 'Sans avis'], array_column($answers, 'title'));
        self::assertSame(SurveyTestDataSeeder::UNVOTED_NO, $answers[0]['id'] ?? null);
        self::assertNotContains(SurveyTestDataSeeder::UNVOTED_YES, array_column($answers, 'id'));
    }

    public function testPatchQuestionPublishesTheUnpublishedOne(): void
    {
        $this->testSuccess(Request::METHOD_PATCH, self::PENDING_ITEM, $this->patch(['published' => true]), Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['EQUAL'] => ['published' => true, 'title' => SurveyTestDataSeeder::PENDING_TITLE, 'nbAnswer' => 2],
        ]);

        $this->testSuccess(Request::METHOD_GET, self::PENDING_ITEM, [], Response::HTTP_OK);
    }

    /**
     * Les réponses votées sont figées, mais l'intitulé reste modifiable, et renvoyer les mêmes
     * réponses n'est pas un changement.
     */
    public function testPatchVotedQuestionStillChangesItsTitle(): void
    {
        $this->testSuccess(Request::METHOD_PATCH, self::ITEM, $this->patch([
            'title' => 'Votre langage ?',
            'answers' => [
                ['id' => SurveyTestDataSeeder::ANCHOR_PHP, 'title' => 'PHP'],
                ['id' => SurveyTestDataSeeder::ANCHOR_PYTHON, 'title' => 'Python'],
                ['id' => SurveyTestDataSeeder::ANCHOR_GO, 'title' => 'Go'],
            ],
        ]), Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['EQUAL'] => ['title' => 'Votre langage ?', 'nbVote' => 8],
        ]);
    }

    public static function providePatchQuestionException(): Generator
    {
        $answers = [
            ['id' => SurveyTestDataSeeder::ANCHOR_PHP, 'title' => 'PHP'],
            ['id' => SurveyTestDataSeeder::ANCHOR_PYTHON, 'title' => 'Python'],
        ];
        $frozen = 'The answers of a question cannot change once someone has voted.';

        yield 'Remove a voted answer' => [self::ITEM, ['answers' => $answers], Response::HTTP_CONFLICT, $frozen];
        yield 'Rename an answer once voted' => [
            self::ITEM,
            ['answers' => [...$answers, ['id' => SurveyTestDataSeeder::ANCHOR_GO, 'title' => 'Golang']]],
            Response::HTTP_CONFLICT,
            $frozen,
        ];
        yield 'Add an answer once voted' => [
            self::ITEM,
            ['answers' => [...$answers, ['id' => SurveyTestDataSeeder::ANCHOR_GO, 'title' => 'Go'], ['title' => 'Rust']]],
            Response::HTTP_CONFLICT,
            $frozen,
        ];
        yield 'Answer of another question' => [
            self::UNVOTED_ITEM,
            ['answers' => [['id' => SurveyTestDataSeeder::UNVOTED_YES, 'title' => 'Oui'], ['id' => SurveyTestDataSeeder::ANCHOR_GO, 'title' => 'Go']]],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            sprintf('The answer "%s" does not belong to this question.', SurveyTestDataSeeder::ANCHOR_GO),
        ];
        yield 'Answer id is not an identifier' => [
            self::UNVOTED_ITEM,
            ['answers' => [['id' => 'yes', 'title' => 'Oui'], ['title' => 'Non']]],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'answers[0][id]: This value is not a valid UUID.',
        ];
        yield 'Answer id is empty' => [
            self::UNVOTED_ITEM,
            ['answers' => [['id' => '', 'title' => 'Oui'], ['title' => 'Non']]],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'answers[0][id]: This value should not be blank.',
        ];
        yield 'Answer id of an unused UUID version' => [
            self::UNVOTED_ITEM,
            ['answers' => [['id' => '01890a5d-ac96-774b-bcce-b302099a8057', 'title' => 'Oui'], ['title' => 'Non']]],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'answers[0][id]: This value is not a valid UUID.',
        ];
        yield 'Title of another question' => [self::UNVOTED_ITEM, ['title' => 'Question 3'], Response::HTTP_CONFLICT, 'A survey question already has this title.'];
        yield 'Title too long' => [
            self::UNVOTED_ITEM,
            ['title' => str_repeat('a', 101)],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'title: The title must be at most 100 characters long.',
        ];
    }

    #[DataProvider('providePatchQuestionException')]
    public function testPatchQuestionException(string $uri, array $payload, int $code, string $message): void
    {
        $this->testException(Request::METHOD_PATCH, $uri, $this->patch($payload), [
            'class' => ClientExceptionInterface::class,
            'code' => $code,
            'message' => $message,
        ]);
    }

    public static function provideAdministratorOperations(): Generator
    {
        $operations = [
            'Patch' => [Request::METHOD_PATCH, self::PENDING_ITEM],
            'Delete' => [Request::METHOD_DELETE, self::PENDING_ITEM],
        ];

        foreach ($operations as $name => [$method, $uri]) {
            yield $name . ' without token' => [$method, $uri, [], Response::HTTP_UNAUTHORIZED];
            yield $name . ' as member' => [$method, $uri, ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER']], Response::HTTP_FORBIDDEN];
            yield $name . ' as moderator' => [$method, $uri, ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MODER']], Response::HTTP_FORBIDDEN];
        }
    }

    #[DataProvider('provideAdministratorOperations')]
    public function testOnlyAnAdministratorTouchesAQuestion(string $method, string $uri, array $options, int $code): void
    {
        if (Request::METHOD_PATCH === $method) {
            $options += ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['published' => true]];
        }

        $this->testException($method, $uri, $options, [
            'class' => ClientExceptionInterface::class,
            'code' => $code,
            'message' => null,
        ]);
    }

    public function testDeleteQuestionRemovesItWithItsAnswers(): void
    {
        $this->testSuccess(Request::METHOD_DELETE, self::ITEM, self::ADMIN, Response::HTTP_NO_CONTENT);

        $this->assertNotFound(Request::METHOD_GET, self::ITEM, []);
        $this->assertNotFound(Request::METHOD_PATCH, self::ANSWERS . '/' . SurveyTestDataSeeder::ANCHOR_PHP . '/increment', ['headers' => ['Content-Type' => self::MERGE_PATCH]]);
    }

    public function testColAnswerListsTheAnswersOfAQuestionInOrder(): void
    {
        $response = $this->request(Request::METHOD_GET, self::ANSWERS, ['query' => ['question' => SurveyTestDataSeeder::ANCHOR_ID]]);

        self::assertNotNull($response);
        self::assertSame([
            ['id' => SurveyTestDataSeeder::ANCHOR_PHP, 'title' => 'PHP', 'nbVote' => 5, 'ordre' => 0, 'questionId' => SurveyTestDataSeeder::ANCHOR_ID],
            ['id' => SurveyTestDataSeeder::ANCHOR_PYTHON, 'title' => 'Python', 'nbVote' => 3, 'ordre' => 1, 'questionId' => SurveyTestDataSeeder::ANCHOR_ID],
            ['id' => SurveyTestDataSeeder::ANCHOR_GO, 'title' => 'Go', 'nbVote' => 0, 'ordre' => 2, 'questionId' => SurveyTestDataSeeder::ANCHOR_ID],
        ], $response->toArray());
    }

    public function testColAnswerCanBeReversed(): void
    {
        $response = $this->request(Request::METHOD_GET, self::ANSWERS, [
            'query' => ['question' => SurveyTestDataSeeder::ANCHOR_ID, 'order' => ['ordre' => 'desc']],
        ]);

        self::assertNotNull($response);
        self::assertSame(['Go', 'Python', 'PHP'], array_column($response->toArray(), 'title'));
    }

    public function testColAnswerOfAnUnpublishedQuestionAsTheAdministrator(): void
    {
        $response = $this->request(Request::METHOD_GET, self::ANSWERS, ['query' => ['question' => SurveyTestDataSeeder::PENDING_ID]] + $this->as('user_admin'));

        self::assertNotNull($response);
        self::assertSame(['Bleu', 'Rouge'], array_column($response->toArray(), 'title'));
    }

    public static function provideColAnswerWithoutAQuestion(): Generator
    {
        yield 'No question' => [[]];
        yield 'Not an identifier' => [['question' => 'question-1']];
    }

    #[DataProvider('provideColAnswerWithoutAQuestion')]
    public function testColAnswerRequiresAQuestion(array $query): void
    {
        $this->testException(Request::METHOD_GET, self::ANSWERS, ['query' => $query], [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_UNPROCESSABLE_ENTITY,
            'message' => null,
        ]);
    }

    /**
     * Le vote est anonyme, et se voit aussitôt dans les résultats : les lectures ne sont pas en cache.
     */
    public function testIncrementCountsAVoteAnonymouslyAndShowsItAtOnce(): void
    {
        $before = $this->request(Request::METHOD_GET, self::ITEM);
        self::assertNotNull($before);
        self::assertSame(8, $before->toArray()['nbVote']);

        $response = $this->request(Request::METHOD_PATCH, self::ANSWERS . '/' . SurveyTestDataSeeder::ANCHOR_GO . '/increment', [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
        ]);

        self::assertNotNull($response);
        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());

        $after = $this->request(Request::METHOD_GET, self::ITEM);
        self::assertNotNull($after);
        self::assertSame(9, $after->toArray()['nbVote']);
        self::assertSame([5, 3, 1], array_column($after->toArray()['answers'], 'nbVote'));
    }

    /**
     * Le premier vote fige les réponses d'une question qui n'en avait aucun.
     */
    public function testAFirstVoteFreezesTheAnswers(): void
    {
        $this->request(Request::METHOD_PATCH, self::ANSWERS . '/' . SurveyTestDataSeeder::UNVOTED_YES . '/increment', [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
        ]);

        $this->testException(Request::METHOD_PATCH, self::UNVOTED_ITEM, $this->patch([
            'answers' => [['id' => SurveyTestDataSeeder::UNVOTED_YES, 'title' => 'Oui'], ['title' => 'Peut-être']],
        ]), [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_CONFLICT,
            'message' => null,
        ]);
    }

    public static function provideNotFound(): Generator
    {
        $increment = ['headers' => ['Content-Type' => self::MERGE_PATCH]];
        $patch = self::ADMIN + $increment + ['json' => ['published' => true]];

        yield 'Get unknown' => [Request::METHOD_GET, self::UNKNOWN_ITEM, []];
        yield 'Patch unknown' => [Request::METHOD_PATCH, self::UNKNOWN_ITEM, $patch];
        yield 'Delete unknown' => [Request::METHOD_DELETE, self::UNKNOWN_ITEM, self::ADMIN];
        yield 'Get invalid id' => [Request::METHOD_GET, self::INVALID_ITEM, []];
        yield 'Answers of an unknown question' => [Request::METHOD_GET, self::ANSWERS . '?question=550e8400-e29b-41d4-a716-446655440099', []];
        yield 'Vote for an unknown answer' => [Request::METHOD_PATCH, self::ANSWERS . '/550e8400-e29b-41d4-a716-446655440099/increment', $increment];
        yield 'Vote on an unpublished question' => [Request::METHOD_PATCH, self::ANSWERS . '/' . SurveyTestDataSeeder::PENDING_ANSWER . '/increment', $increment];
        yield 'Get an answer by id' => [Request::METHOD_GET, self::ANSWERS . '/' . SurveyTestDataSeeder::ANCHOR_PHP, []];
    }

    #[DataProvider('provideNotFound')]
    public function testNotFound(string $method, string $uri, array $options): void
    {
        $this->assertNotFound($method, $uri, $options);
    }

    /**
     * @param array<string, mixed> $query
     * @param list<int>            $expected numéros des questions attendues, dans l'ordre
     */
    #[DataProvider('provideLists')]
    public function testColQuestionReturnsExactlyTheRequestedPage(?string $user, array $query, array $expected, int $total, int $pages): void
    {
        $response = $this->request(Request::METHOD_GET, self::URL_API_OPE, ['query' => $query] + $this->as($user));
        self::assertNotNull($response);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());

        self::assertSame(
            array_map(static fn (int $index): string => 'Question ' . $index, $expected),
            array_column($response->toArray(), 'title'),
        );
        self::assertSame((string) $total, $response->getHeaders()['x-total-count'][0]);
        self::assertSame((string) $pages, $response->getHeaders()['x-total-pages'][0]);
    }

    public static function provideLists(): Generator
    {
        $all = [4, 3, 2, 1];
        $published = [3, 2, 1];

        yield 'Second page' => [null, ['page' => 2, 'itemsPerPage' => 2], [1], 3, 2];
        yield 'One per page' => ['user_admin', ['itemsPerPage' => 1], [4], 4, 4];
        yield 'Beyond the last page' => [null, ['page' => 99], [], 3, 1];
        yield 'More than the maximum per page' => [null, ['itemsPerPage' => 1000], $published, 3, 1];

        foreach (['0', '-1', 'abc', '99999999999999999999'] as $unreadable) {
            yield sprintf('Unreadable page "%s"', $unreadable) => [null, ['page' => $unreadable], $published, 3, 1];
            yield sprintf('Unreadable size "%s"', $unreadable) => [null, ['itemsPerPage' => $unreadable], $published, 3, 1];
        }
        yield 'Page given as a list' => [null, ['page' => ['1']], $published, 3, 1];

        yield 'Oldest first' => ['user_admin', ['order' => ['createdAt' => 'asc']], [1, 2, 3, 4], 4, 1];
        yield 'By title' => [null, ['order' => ['title' => 'asc']], [1, 2, 3], 3, 1];
        yield 'Fewest answers last, then by title' => ['user_admin', ['order' => ['nbAnswer' => 'desc', 'title' => 'desc']], [1, 4, 3, 2], 4, 1];
        yield 'Fewest votes first, then by title' => ['user_admin', ['order' => ['nbVote' => 'asc', 'title' => 'asc']], [2, 3, 4, 1], 4, 1];
        yield 'Unpublished first, then by title' => ['user_admin', ['order' => ['published' => 'asc', 'title' => 'asc']], [4, 1, 2, 3], 4, 1];
        yield 'Published first, then by title' => ['user_admin', ['order' => ['published' => 'desc', 'title' => 'desc']], [3, 2, 1, 4], 4, 1];

        // Un tri illisible est ignoré, jamais refusé : la liste garde son ordre habituel.
        yield 'Unknown direction' => [null, ['order' => ['title' => 'sideways']], $published, 3, 1];
        yield 'Unknown field' => [null, ['order' => ['slug' => 'asc']], $published, 3, 1];
        yield 'Order without a field' => [null, ['order' => 'title'], $published, 3, 1];
        yield 'Direction given as a list' => [null, ['order' => ['title' => ['asc']]], $published, 3, 1];

        yield 'Admin sees published ones only' => ['user_admin', ['published' => '1'], $published, 3, 1];
        yield 'Admin sees unpublished ones only' => ['user_admin', ['published' => '0'], [4], 1, 1];
        yield 'Unreadable publication' => ['user_admin', ['published' => 'maybe'], $all, 4, 1];
        yield 'Empty publication' => ['user_admin', ['published' => ''], $all, 4, 1];
        yield 'Publication made of a space' => ['user_admin', ['published' => ' '], $all, 4, 1];
        yield 'Empty publication, as a visitor' => [null, ['published' => ''], $published, 3, 1];
        yield 'Publication given as a list' => ['user_admin', ['published' => ['1']], $all, 4, 1];
        yield 'Moderator asks for unpublished ones' => ['user_moder', ['published' => '0'], [], 0, 0];

        yield 'Search in a title' => [null, ['q' => 'question 2'], [2], 1, 1];
        yield 'Search in an answer, with spaces around' => [null, ['q' => ' pyth '], [1], 1, 1];
        yield 'Admin searches an answer of an unpublished one' => ['user_admin', ['q' => 'ROUGE'], [4], 1, 1];
        yield 'Search and publication' => ['user_admin', ['q' => 'rouge', 'published' => '1'], [], 0, 0];
        yield 'Search is paginated' => ['user_admin', ['q' => 'question', 'page' => 2, 'itemsPerPage' => 3], [1], 4, 2];
        yield 'The slug is not searched' => [null, ['q' => 'question-1'], [], 0, 0];
        yield 'Empty search' => [null, ['q' => ''], $published, 3, 1];
        yield 'Search given as a list' => [null, ['q' => ['question 1']], $published, 3, 1];

        // Les jokers de LIKE sont des caractères comme les autres.
        foreach (['%', '_', '\\'] as $wildcard) {
            yield sprintf('Wildcard "%s"', $wildcard) => [null, ['q' => $wildcard], [], 0, 0];
        }
    }

    /**
     * La question la plus votée n'est pas celle qui a le plus de réponses.
     */
    public function testColQuestionSortsByNumberOfAnswers(): void
    {
        $this->revise(['answers' => [['title' => 'Oui'], ['title' => 'Non'], ['title' => 'Peut-être'], ['title' => 'Sans avis']]], self::UNVOTED_ITEM);

        $list = $this->ok(Request::METHOD_GET, self::URL_API_OPE, ['query' => ['order' => ['nbAnswer' => 'desc']]]);

        self::assertSame(['Question 2', 'Question 1', 'Question 3'], array_column($list, 'title'));
        self::assertSame([4, 3, 2], array_column($list, 'nbAnswer'));
    }

    public function testColQuestionSortsATitleWithoutItsAccents(): void
    {
        $this->revise(['title' => 'Éclair']);

        $list = $this->ok(Request::METHOD_GET, self::URL_API_OPE, ['query' => ['order' => ['title' => 'asc']]]);

        self::assertSame(['Éclair', 'Question 2', 'Question 3'], array_column($list, 'title'));
    }

    public function testSearchIgnoresAccentsAndCase(): void
    {
        $this->ok(Request::METHOD_POST, self::URL_API_OPE, ['json' => [
            'title' => 'Votre saison préférée ?',
            'answers' => [['title' => 'Été'], ['title' => 'Hiver']],
            'published' => true,
        ]], 'user_admin', Response::HTTP_CREATED);

        foreach (['PREFEREE', 'ete', 'ÉTÉ'] as $search) {
            $list = $this->ok(Request::METHOD_GET, self::URL_API_OPE, ['query' => ['q' => $search]]);
            self::assertSame(['Votre saison préférée ?'], array_column($list, 'title'), $search);
        }
    }

    public function testSearchFindsALigatureAndItsTwoLetters(): void
    {
        $this->ok(Request::METHOD_POST, self::URL_API_OPE, ['json' => [
            'title' => 'Votre œuvre préférée ?',
            'answers' => [['title' => 'Ægir'], ['title' => 'Coexister']],
            'published' => true,
        ]], 'user_admin', Response::HTTP_CREATED);

        foreach (['oeuvre', 'ŒUVRE', 'AEGIR', 'æg', 'cœx'] as $search) {
            $list = $this->ok(Request::METHOD_GET, self::URL_API_OPE, ['query' => ['q' => $search]]);
            self::assertSame(['Votre œuvre préférée ?'], array_column($list, 'title'), $search);
        }

        self::assertSame([], $this->ok(Request::METHOD_GET, self::URL_API_OPE, ['query' => ['q' => 'ouvre']]));
    }

    /**
     * Le statut de publication ne dit rien à qui ne voit que des questions publiées.
     */
    public function testOnlyTheAdministratorReadsThePublication(): void
    {
        foreach ([null, 'user_member', 'user_moder'] as $user) {
            self::assertArrayNotHasKey('published', $this->ok(Request::METHOD_GET, self::ITEM, [], $user));

            foreach ($this->ok(Request::METHOD_GET, self::URL_API_OPE, [], $user) as $question) {
                self::assertIsArray($question);
                self::assertArrayNotHasKey('published', $question);
            }
        }

        self::assertTrue($this->ok(Request::METHOD_GET, self::ITEM, [], 'user_admin')['published']);
    }

    public function testAQuestionIsReadByItsIdentifierInUpperCaseToo(): void
    {
        $question = $this->ok(Request::METHOD_GET, self::URL_API_OPE . '/' . strtoupper(SurveyTestDataSeeder::ANCHOR_ID));

        self::assertSame(SurveyTestDataSeeder::ANCHOR_ID, $question['id']);
        $seededAt = new DateTimeImmutable('2026-01-01 10:00:00')->format(DateTimeInterface::ATOM);
        self::assertSame($seededAt, $question['createdAt']);
        self::assertSame($seededAt, $question['updatedAt']);
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string>         $answers
     */
    #[DataProvider('provideAcceptedCreations')]
    public function testPostQuestionStoresWhatItAnswers(array $payload, string $title, string $slug, array $answers): void
    {
        $created = $this->ok(Request::METHOD_POST, self::URL_API_OPE, ['json' => $payload + self::PAYLOAD], 'user_admin', Response::HTTP_CREATED);
        self::assertIsString($created['id']);

        foreach ([$created, $this->ok(Request::METHOD_GET, self::URL_API_OPE . '/' . $created['id'], [], 'user_admin')] as $question) {
            self::assertSame($title, $question['title']);
            self::assertSame($slug, $question['slug']);
            self::assertIsArray($question['answers']);
            self::assertSame($answers, array_column($question['answers'], 'title'));
            self::assertSame(range(0, count($answers) - 1), array_column($question['answers'], 'ordre'));
            self::assertSame(count($answers), $question['nbAnswer']);
            self::assertSame(0, $question['nbVote']);
            self::assertFalse($question['published']);
        }
    }

    public static function provideAcceptedCreations(): Generator
    {
        $title = self::PAYLOAD['title'];
        $slug = 'votre-langage-prefere';
        $list = static fn (string ...$titles): array => ['answers' => array_map(static fn (string $answer): array => ['title' => $answer], $titles)];
        $eight = array_map(static fn (int $i): string => 'Réponse ' . $i, range(1, 8));

        yield 'Spaces around are removed' => [['title' => '  Un titre  '] + $list(' PHP ', "\tGo\n"), 'Un titre', 'un-titre', ['PHP', 'Go']];
        yield 'Longest title, counted in characters' => [['title' => str_repeat('é', 100)], str_repeat('é', 100), str_repeat('e', 100), ['PHP', 'Python']];
        // Les espaces autour sont retirés : ils ne comptent pas dans la longueur.
        yield 'Longest texts, with spaces around' => [
            ['title' => ' ' . str_repeat('é', 100) . ' '] + $list(' ' . str_repeat('b', 100) . "\n", 'Go'),
            str_repeat('é', 100),
            str_repeat('e', 100),
            [str_repeat('b', 100), 'Go'],
        ];
        yield 'Shortest title' => [['title' => 'Où'], 'Où', 'ou', ['PHP', 'Python']];
        yield 'Longest and shortest answers' => [$list(str_repeat('é', 100), 'ab'), $title, $slug, [str_repeat('é', 100), 'ab']];
        yield 'Eight answers' => [$list(...$eight), $title, $slug, $eight];
        yield 'Answers made of emojis' => [$list('👍👍', '👎👎'), $title, $slug, ['👍👍', '👎👎']];
        yield 'Answers that only differ by an accent' => [$list('été', 'ete'), $title, $slug, ['été', 'ete']];
        yield 'HTML is a text like any other' => [['title' => '<b>Oui</b>'], '<b>Oui</b>', 'b-oui-b', ['PHP', 'Python']];
        yield 'Computed fields are ignored' => [['nbVote' => 99, 'slug' => 'autre', 'createdAt' => '2000-01-01'], $title, $slug, ['PHP', 'Python']];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideRefusedCreations')]
    public function testPostQuestionIsRefusedAndStoresNothing(array $payload, int $code, string $message, string $language = 'en'): void
    {
        $this->fails(Request::METHOD_POST, self::URL_API_OPE, $code, [
            'headers' => ['Accept-Language' => $language],
            'json' => $payload + self::PAYLOAD,
        ], 'user_admin', $message);

        self::assertCount(4, $this->ok(Request::METHOD_GET, self::URL_API_OPE, [], 'user_admin'));
    }

    public static function provideRefusedCreations(): Generator
    {
        $invalid = Response::HTTP_UNPROCESSABLE_ENTITY;
        $unreadable = Response::HTTP_BAD_REQUEST;
        $python = ['title' => 'Python'];
        $answer = static fn (mixed $title): array => ['answers' => [['title' => $title], $python]];

        yield 'Title made of spaces' => [['title' => '    '], $invalid, 'title: This value should not be blank.'];
        yield 'Title too short without its spaces' => [['title' => '  a  '], $invalid, 'title: The title must be at least 2 characters long.'];
        yield 'Title too long' => [['title' => str_repeat('é', 101)], $invalid, 'title: The title must be at most 100 characters long.'];
        yield 'Title without a letter or a digit' => [['title' => '???'], $invalid, 'The title or name must contain at least one letter or digit.'];
        yield 'Title with a null character' => [['title' => "Ab\0cd"], $invalid, 'A text cannot contain control characters.'];
        yield 'Title null' => [['title' => null], $unreadable, 'The input data is misformatted.'];
        yield 'Title is a number' => [['title' => 12], $unreadable, 'The input data is misformatted.'];
        yield 'Title is a list' => [['title' => ['Titre']], $unreadable, 'The input data is misformatted.'];
        yield 'Publication is a text' => [['published' => 'yes'], $unreadable, 'The input data is misformatted.'];
        yield 'Publication null' => [['published' => null], $unreadable, 'The input data is misformatted.'];
        yield 'An identifier is not chosen' => [['id' => self::UNKNOWN_ID], $unreadable, 'Update is not allowed for this operation.'];

        yield 'No answer' => [['answers' => []], $invalid, 'answers: A question must have at least 2 answers.'];
        yield 'Answers null' => [['answers' => null], $unreadable, 'The input data is misformatted.'];
        yield 'Answers are texts' => [['answers' => ['PHP', 'Python']], $invalid, 'answers[0]: '];
        yield 'Answers are null' => [['answers' => [null, null]], $invalid, 'answers[0]: This value should not be null.'];
        yield 'One answer is null' => [['answers' => [$python, ['title' => 'PHP'], null]], $invalid, 'answers[2]: This value should not be null.'];
        yield 'Answer without a title' => [['answers' => [[], $python]], $invalid, 'answers[0][title]: This field is missing.'];
        yield 'Answer title null' => [$answer(null), $invalid, 'answers[0][title]: This value should not be blank.'];
        yield 'Answer title empty' => [$answer(''), $invalid, 'answers[0][title]: This value should not be blank.'];
        yield 'Answer title is a number' => [$answer(12), $invalid, 'answers[0][title]: This value should be of type string.'];
        yield 'Answer title is a list' => [$answer(['PHP']), $invalid, 'answers[0][title]: This value should be of type string.'];
        yield 'Answer made of spaces' => [$answer('   '), $invalid, 'answers[0][title]: This value should not be blank.'];
        yield 'Answer too short without its spaces' => [$answer(' a '), $invalid, 'answers[0][title]: The answer must be at least 2 characters long.'];
        yield 'Answer too long' => [$answer(str_repeat('é', 101)), $invalid, 'answers[0][title]: The answer must be at most 100 characters long.'];
        yield 'Answer with a null character' => [$answer("P\0HP"), $invalid, 'A text cannot contain control characters.'];
        yield 'Answer with an identifier' => [
            ['answers' => [['id' => SurveyTestDataSeeder::ANCHOR_PHP, 'title' => 'Java'], $python]],
            $invalid,
            'answers[0][id]: This field was not expected.',
        ];
        yield 'Same answer, spaces and case aside' => [$answer(' PYTHON '), $invalid, 'Two answers of a question cannot have the same title.'];
        yield 'Same answer, accented' => [['answers' => [['title' => 'ÉTÉ'], ['title' => 'été']]], $invalid, 'Two answers of a question cannot have the same title.'];
        yield 'Same answer, in French' => [$answer('python'), $invalid, 'ne peuvent pas avoir le même titre.', 'fr'];

        // Le titre donne le slug : deux titres de même slug se disputent la même adresse.
        yield 'Title taken, another case' => [['title' => 'QUESTION 1'], Response::HTTP_CONFLICT, 'A survey question already has this title.'];
        yield 'Title taken, punctuation aside' => [['title' => 'Question: 1 ?'], Response::HTTP_CONFLICT, 'A survey question already has this title.'];
        yield 'Title of an unpublished question' => [['title' => SurveyTestDataSeeder::PENDING_TITLE], Response::HTTP_CONFLICT, 'A survey question already has this title.'];
    }

    public function testPostQuestionReportsEveryMistakeAtOnce(): void
    {
        $response = $this->request(Request::METHOD_POST, self::URL_API_OPE, ['json' => ['title' => 'Q', 'answers' => [['title' => 'P']]]] + $this->as('user_admin'));

        self::assertNotNull($response);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertSame(['title', 'answers', 'answers[0][title]'], array_column($response->toArray(false)['violations'], 'propertyPath'));
    }

    public static function provideUnreadableBodies(): Generator
    {
        yield 'Truncated' => ['{'];
        yield 'Empty' => [''];
        yield 'Null' => ['null'];
        yield 'Broken encoding' => ["{\"title\":\"a\xff b\"}"];
    }

    #[DataProvider('provideUnreadableBodies')]
    public function testAnUnreadableBodyIsRefused(string $body): void
    {
        $this->fails(Request::METHOD_POST, self::URL_API_OPE, Response::HTTP_BAD_REQUEST, [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => $body,
        ], 'user_admin');
    }

    public function testAModeratorCreatesNoQuestion(): void
    {
        $this->fails(Request::METHOD_POST, self::URL_API_OPE, Response::HTTP_FORBIDDEN, ['json' => self::PAYLOAD], 'user_moder');
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideCorrectionsWithoutEffect')]
    public function testACorrectionThatChangesNothingLeavesTheQuestionAsItWas(array $payload): void
    {
        $before = $this->ok(Request::METHOD_GET, self::ITEM, [], 'user_admin');

        self::assertSame($before, $this->revise($payload));
        self::assertSame($before, $this->ok(Request::METHOD_GET, self::ITEM, [], 'user_admin'));
    }

    public static function provideCorrectionsWithoutEffect(): Generator
    {
        yield 'Null means unchanged' => [['title' => null, 'answers' => null, 'published' => null]];
        yield 'Same title' => [['title' => SurveyTestDataSeeder::ANCHOR_TITLE]];
        yield 'Already published' => [['published' => true]];
        yield 'Computed fields are ignored' => [['nbVote' => 0, 'nbAnswer' => 0, 'slug' => 'autre', 'createdAt' => '2000-01-01']];
    }

    public function testTheSpacesAroundTheLongestCorrectedTitleAreRemoved(): void
    {
        self::assertSame(str_repeat('é', 100), $this->revise(['title' => ' ' . str_repeat('é', 100) . "\n"])['title']);
        self::assertSame(str_repeat('é', 100), $this->ok(Request::METHOD_GET, self::ITEM)['title']);
    }

    /**
     * @param list<array<string, string|null>> $answers
     * @param list<string>                     $expected
     * @param list<string|null>                $ids      identifiant attendu, `null` pour une nouvelle réponse
     */
    #[DataProvider('provideRevisedAnswers')]
    public function testTheAnswersOfAnUnvotedQuestionAreReplaced(array $answers, array $expected, array $ids): void
    {
        $known = [SurveyTestDataSeeder::UNVOTED_YES, SurveyTestDataSeeder::UNVOTED_NO];
        $revised = $this->revise(['answers' => $answers], self::UNVOTED_ITEM);

        self::assertSame('Question 2', $revised['title']);
        self::assertNotSame($revised['createdAt'], $revised['updatedAt']);

        foreach ([$revised, $this->ok(Request::METHOD_GET, self::UNVOTED_ITEM)] as $question) {
            self::assertIsArray($question['answers']);
            self::assertSame($expected, array_column($question['answers'], 'title'));
            self::assertSame(array_keys($expected), array_column($question['answers'], 'ordre'));
            self::assertSame($ids, array_map(
                static fn (mixed $id): ?string => is_string($id) && in_array($id, $known, true) ? $id : null,
                array_column($question['answers'], 'id'),
            ));
        }
    }

    public static function provideRevisedAnswers(): Generator
    {
        $yes = SurveyTestDataSeeder::UNVOTED_YES;
        $no = SurveyTestDataSeeder::UNVOTED_NO;

        yield 'Reordered' => [[['id' => $no, 'title' => 'Non'], ['id' => $yes, 'title' => 'Oui']], ['Non', 'Oui'], [$no, $yes]];
        yield 'Longest answers, with spaces around' => [
            [['id' => $yes, 'title' => ' ' . str_repeat('é', 100) . ' '], ['title' => str_repeat('b', 100) . "\n"]],
            [str_repeat('é', 100), str_repeat('b', 100)],
            [$yes, null],
        ];
        yield 'Titles swapped' => [[['id' => $yes, 'title' => 'Non'], ['id' => $no, 'title' => 'Oui']], ['Non', 'Oui'], [$yes, $no]];
        yield 'Case changed' => [[['id' => $yes, 'title' => 'OUI'], ['id' => $no, 'title' => 'Non']], ['OUI', 'Non'], [$yes, $no]];
        yield 'One inserted in the middle' => [
            [['id' => $yes, 'title' => 'Oui'], ['title' => 'Peut-être'], ['id' => $no, 'title' => 'Non']],
            ['Oui', 'Peut-être', 'Non'],
            [$yes, null, $no],
        ];
        yield 'All replaced, under the same titles' => [[['title' => 'Non'], ['title' => 'Oui']], ['Non', 'Oui'], [null, null]];
        yield 'A null identifier means a new answer' => [[['id' => $yes, 'title' => 'Oui'], ['id' => null, 'title' => 'Jamais']], ['Oui', 'Jamais'], [$yes, null]];
        yield 'Identifier in upper case' => [[['id' => strtoupper($no), 'title' => 'Non'], ['title' => 'Sans avis']], ['Non', 'Sans avis'], [$no, null]];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideRefusedCorrections')]
    public function testARefusedCorrectionChangesNothing(string $item, array $payload, int $code, string $message): void
    {
        $before = $this->ok(Request::METHOD_GET, $item, [], 'user_admin');

        $this->fails(Request::METHOD_PATCH, $item, $code, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => $payload], 'user_admin', $message);

        self::assertSame($before, $this->ok(Request::METHOD_GET, $item, [], 'user_admin'));
    }

    public static function provideRefusedCorrections(): Generator
    {
        $invalid = Response::HTTP_UNPROCESSABLE_ENTITY;
        $yes = ['id' => SurveyTestDataSeeder::UNVOTED_YES, 'title' => 'Oui'];
        $frozen = 'The answers of a question cannot change once someone has voted.';

        yield 'Votes freeze the order too' => [
            self::ITEM,
            ['answers' => [
                ['id' => SurveyTestDataSeeder::ANCHOR_PYTHON, 'title' => 'Python'],
                ['id' => SurveyTestDataSeeder::ANCHOR_PHP, 'title' => 'PHP'],
                ['id' => SurveyTestDataSeeder::ANCHOR_GO, 'title' => 'Go'],
            ]],
            Response::HTTP_CONFLICT,
            $frozen,
        ];
        yield 'New answers under the voted titles are not the voted answers' => [
            self::ITEM,
            ['answers' => [['title' => 'PHP'], ['title' => 'Python'], ['title' => 'Go']]],
            Response::HTTP_CONFLICT,
            $frozen,
        ];
        yield 'The title does not change without the frozen answers' => [
            self::ITEM,
            ['title' => 'Autre titre', 'published' => false, 'answers' => [['title' => 'Java'], ['title' => 'Rust']]],
            Response::HTTP_CONFLICT,
            $frozen,
        ];
        yield 'The answers do not change without the title' => [
            self::UNVOTED_ITEM,
            ['title' => 'question 3', 'answers' => [['title' => 'Java'], ['title' => 'Rust']]],
            Response::HTTP_CONFLICT,
            'A survey question already has this title.',
        ];
        yield 'Title empty' => [self::ITEM, ['title' => ''], $invalid, 'title: The title must be at least 2 characters long.'];
        yield 'Title made of spaces' => [self::ITEM, ['title' => '   '], $invalid, 'title: The title must be at least 2 characters long.'];
        yield 'Title without a letter or a digit' => [self::ITEM, ['title' => '???'], $invalid, 'The title or name must contain at least one letter or digit.'];
        yield 'Publication is a text' => [self::ITEM, ['published' => 'no'], Response::HTTP_BAD_REQUEST, 'The input data is misformatted.'];
        yield 'No answer left' => [self::UNVOTED_ITEM, ['answers' => []], $invalid, 'answers: A question must have at least 2 answers.'];
        yield 'One answer left' => [self::UNVOTED_ITEM, ['answers' => [$yes]], $invalid, 'answers: A question must have at least 2 answers.'];
        yield 'Nine answers' => [
            self::UNVOTED_ITEM,
            ['answers' => array_map(static fn (int $i): array => ['title' => 'Réponse ' . $i], range(1, 9))],
            $invalid,
            'answers: A question cannot have more than 8 answers.',
        ];
        yield 'Same answer twice' => [self::UNVOTED_ITEM, ['answers' => [$yes, ['title' => 'OUI']]], $invalid, 'Two answers of a question cannot have the same title.'];
        yield 'Same identifier twice' => [
            self::UNVOTED_ITEM,
            ['answers' => [$yes, ['id' => strtoupper($yes['id']), 'title' => 'Non']]],
            $invalid,
            sprintf('The answer "%s" is listed more than once.', $yes['id']),
        ];
        yield 'Unknown identifier' => [
            self::UNVOTED_ITEM,
            ['answers' => [$yes, ['id' => self::UNKNOWN_ID, 'title' => 'Non']]],
            $invalid,
            sprintf('The answer "%s" does not belong to this question.', self::UNKNOWN_ID),
        ];
        yield 'Identifier is a number' => [self::UNVOTED_ITEM, ['answers' => [$yes, ['id' => 12, 'title' => 'Non']]], $invalid, 'answers[1][id]: This value should be of type string.'];
        yield 'Answer without a title' => [self::UNVOTED_ITEM, ['answers' => [$yes, ['id' => SurveyTestDataSeeder::UNVOTED_NO]]], $invalid, 'answers[1][title]: This field is missing.'];
        yield 'Answers are null' => [self::UNVOTED_ITEM, ['answers' => [null, null]], $invalid, 'answers[0]: This value should not be null.'];
        yield 'One answer is null' => [self::UNVOTED_ITEM, ['answers' => [$yes, ['title' => 'Non'], null]], $invalid, 'answers[2]: This value should not be null.'];
        yield 'Votes are not written' => [self::UNVOTED_ITEM, ['answers' => [['nbVote' => 5] + $yes, ['title' => 'Non']]], $invalid, 'answers[0][nbVote]: This field was not expected.'];
    }

    /**
     * Retirée puis remise, une question garde ses votes ; entre les deux, elle n'existe plus que pour
     * l'administrateur, et ne reçoit aucun vote.
     */
    public function testAnUnpublishedQuestionKeepsItsVotesButReceivesNone(): void
    {
        self::assertFalse($this->revise(['published' => false])['published']);

        $this->fails(Request::METHOD_GET, self::ITEM, Response::HTTP_NOT_FOUND);
        $this->fails(Request::METHOD_GET, self::ANSWERS . '?question=' . SurveyTestDataSeeder::ANCHOR_ID, Response::HTTP_NOT_FOUND);
        self::assertSame(['Question 3', 'Question 2'], array_column($this->ok(Request::METHOD_GET, self::URL_API_OPE), 'title'));

        foreach ([null, 'user_admin'] as $user) {
            $this->fails(Request::METHOD_PATCH, $this->vote(SurveyTestDataSeeder::ANCHOR_PHP), Response::HTTP_NOT_FOUND, [], $user);
        }

        $this->revise(['published' => true]);
        self::assertSame(8, $this->ok(Request::METHOD_GET, self::ITEM)['nbVote']);
    }

    public function testDeletingAQuestionFreesItsTitleAndLeavesTheOthers(): void
    {
        $this->ok(Request::METHOD_DELETE, self::ITEM, [], 'user_admin', Response::HTTP_NO_CONTENT);

        self::assertSame(['Question 4', 'Question 3', 'Question 2'], array_column($this->ok(Request::METHOD_GET, self::URL_API_OPE, [], 'user_admin'), 'title'));
        self::assertSame(['Oui', 'Non'], array_column($this->ok(Request::METHOD_GET, self::ANSWERS . '?question=' . SurveyTestDataSeeder::UNVOTED_ID), 'title'));
        $this->fails(Request::METHOD_DELETE, self::ITEM, Response::HTTP_NOT_FOUND, [], 'user_admin');

        $again = $this->ok(Request::METHOD_POST, self::URL_API_OPE, ['json' => ['title' => SurveyTestDataSeeder::ANCHOR_TITLE] + self::PAYLOAD], 'user_admin', Response::HTTP_CREATED);
        self::assertSame('question-1', $again['slug']);
        self::assertSame(0, $again['nbVote']);
    }

    /**
     * Un vote compte pour un, quoi que dise le corps, et ne touche que sa réponse. Rien n'empêche de
     * voter deux fois ici : la passerelle limite par adresse IP.
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideVotes')]
    public function testAVoteCountsForOne(?string $user, array $options, string $answer = SurveyTestDataSeeder::ANCHOR_PHP): void
    {
        $this->ok(Request::METHOD_PATCH, $this->vote($answer), $options, $user, Response::HTTP_NO_CONTENT);
        self::assertSame([6, 3, 0], $this->votes());

        $this->ok(Request::METHOD_PATCH, $this->vote($answer), $options, $user, Response::HTTP_NO_CONTENT);
        self::assertSame([7, 3, 0], $this->votes());
        self::assertSame([0, 0], array_column($this->ok(Request::METHOD_GET, self::ANSWERS . '?question=' . SurveyTestDataSeeder::UNVOTED_ID), 'nbVote'));
    }

    public static function provideVotes(): Generator
    {
        $mergePatch = ['headers' => ['Content-Type' => self::MERGE_PATCH]];

        yield 'Visitor' => [null, $mergePatch];
        yield 'Member' => ['user_member', $mergePatch];
        yield 'Administrator' => ['user_admin', $mergePatch];
        yield 'Without a content type' => [null, []];
        yield 'As JSON' => [null, ['headers' => ['Content-Type' => 'application/json']]];
        yield 'Asking for fifty votes' => [null, $mergePatch + ['json' => ['nbVote' => 50]]];
        yield 'With an unreadable body' => [null, $mergePatch + ['body' => '{']];
        yield 'Identifier in upper case' => [null, $mergePatch, strtoupper(SurveyTestDataSeeder::ANCHOR_PHP)];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideRefusedVotes')]
    public function testARefusedVoteCountsNothing(string $method, string $uri, array $options, int $code): void
    {
        $this->fails($method, $uri, $code, $options);

        self::assertSame([5, 3, 0], $this->votes());
    }

    public static function provideRefusedVotes(): Generator
    {
        $vote = self::ANSWERS . '/' . SurveyTestDataSeeder::ANCHOR_PHP . '/increment';

        yield 'Invalid token' => [Request::METHOD_PATCH, $vote, ['auth_bearer' => 'x.y.z'], Response::HTTP_UNAUTHORIZED];
        yield 'Identifier of the question' => [Request::METHOD_PATCH, self::ANSWERS . '/' . SurveyTestDataSeeder::ANCHOR_ID . '/increment', [], Response::HTTP_NOT_FOUND];
        yield 'Not an identifier' => [Request::METHOD_PATCH, self::ANSWERS . '/php/increment', [], Response::HTTP_NOT_FOUND];
        yield 'By POST' => [Request::METHOD_POST, $vote, ['json' => []], Response::HTTP_METHOD_NOT_ALLOWED];
        yield 'By a link' => [Request::METHOD_GET, $vote, [], Response::HTTP_METHOD_NOT_ALLOWED];
    }

    public function testARemovedAnswerReceivesNoVote(): void
    {
        $this->revise(['answers' => [['id' => SurveyTestDataSeeder::UNVOTED_YES, 'title' => 'Oui'], ['title' => 'Peut-être']]], self::UNVOTED_ITEM);

        $this->fails(Request::METHOD_PATCH, $this->vote(SurveyTestDataSeeder::UNVOTED_NO), Response::HTTP_NOT_FOUND, [], null, 'Survey answer not found.');
    }

    /**
     * @param array<string, mixed> $query
     * @param list<string>         $expected
     */
    #[DataProvider('provideAnswerLists')]
    public function testColAnswerReturnsEveryAnswerInOrder(array $query, array $expected): void
    {
        $answers = $this->ok(Request::METHOD_GET, self::ANSWERS, ['query' => $query + ['question' => SurveyTestDataSeeder::ANCHOR_ID]]);

        self::assertSame($expected, array_column($answers, 'title'));
    }

    public static function provideAnswerLists(): Generator
    {
        $answers = ['PHP', 'Python', 'Go'];

        yield 'Identifier in upper case' => [['question' => strtoupper(SurveyTestDataSeeder::ANCHOR_ID)], $answers];
        yield 'Ascending' => [['order' => ['ordre' => 'asc']], $answers];
        yield 'Unknown direction' => [['order' => ['ordre' => 'sideways']], $answers];
        yield 'Unknown field' => [['order' => ['title' => 'desc']], $answers];
        yield 'Order without a field' => [['order' => 'desc'], $answers];
        yield 'Never paginated' => [['page' => 2, 'itemsPerPage' => 1], $answers];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideAnswersWithoutAQuestion')]
    public function testColAnswerNamesTheMissingQuestion(string $query, string $message, array $options = []): void
    {
        $response = $this->request(Request::METHOD_GET, self::ANSWERS . $query, $options);

        self::assertNotNull($response);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode(), $response->getContent(false));
        $error = $response->toArray(false);
        self::assertSame('question: ' . $message, $error['detail']);
        self::assertSame(['question'], array_column($error['violations'], 'propertyPath'));
    }

    public static function provideAnswersWithoutAQuestion(): Generator
    {
        $invalid = 'This value is not a valid UUID.';

        yield 'Absent' => ['', 'This value should not be blank.'];
        yield 'Empty' => ['?question=', 'This value should not be blank.'];
        yield 'Not an identifier' => ['?question=nope', $invalid];
        yield 'Identifier with a space' => ['?question=%20' . SurveyTestDataSeeder::ANCHOR_ID, $invalid];
        yield 'Identifier of a version the service does not use' => ['?question=018f4e2a-7b1c-7def-8a12-3456789abcde', $invalid];
        yield 'Unreadable text' => ['?question=%FF', $invalid];
        yield 'A list' => ['?question[]=' . SurveyTestDataSeeder::ANCHOR_ID, 'This value should be of type string.'];
        yield 'In French' => ['?question=nope', "Cette valeur n'est pas un UUID valide.", ['headers' => ['Accept-Language' => 'fr']]];
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<int|string, mixed>
     */
    private function revise(array $payload, string $item = self::ITEM): array
    {
        return $this->ok(Request::METHOD_PATCH, $item, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => $payload], 'user_admin');
    }

    private function vote(string $answerId): string
    {
        return self::ANSWERS . '/' . $answerId . '/increment';
    }

    /**
     * @return list<mixed> votes de PHP, Python et Go
     */
    private function votes(): array
    {
        return array_column($this->ok(Request::METHOD_GET, self::ANSWERS . '?question=' . SurveyTestDataSeeder::ANCHOR_ID), 'nbVote');
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<int|string, mixed>
     */
    private function ok(string $method, string $url, array $options = [], ?string $user = null, int $code = Response::HTTP_OK): array
    {
        $response = $this->request($method, $url, $options + $this->as($user));
        self::assertNotNull($response);
        self::assertSame($code, $response->getStatusCode(), $response->getContent(false));

        return Response::HTTP_NO_CONTENT === $code ? [] : $response->toArray(false);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function fails(string $method, string $url, int $code, array $options = [], ?string $user = null, ?string $message = null): void
    {
        $response = $this->request($method, $url, $options + $this->as($user));
        self::assertNotNull($response);
        self::assertSame($code, $response->getStatusCode(), $response->getContent(false));

        if (null !== $message) {
            self::assertStringContainsString($message, (string) $response->toArray(false)['detail']);
        }
    }

    private function assertNotFound(string $method, string $uri, array $options): void
    {
        $this->testException($method, $uri, $options, [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_NOT_FOUND,
            'message' => null,
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function patch(array $payload): array
    {
        return self::ADMIN + ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => $payload];
    }

    /**
     * @return array<string, string>
     */
    private function as(?string $username): array
    {
        return null === $username ? [] : ['auth_bearer' => $this->getToken($username)];
    }
}
