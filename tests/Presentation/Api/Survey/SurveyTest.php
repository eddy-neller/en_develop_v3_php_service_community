<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Survey;

use App\Application\Shared\Port\TransactionalInterface;
use App\Application\Survey\Port\QuestionRepositoryInterface;
use App\Tests\Presentation\Api\BaseTest;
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
