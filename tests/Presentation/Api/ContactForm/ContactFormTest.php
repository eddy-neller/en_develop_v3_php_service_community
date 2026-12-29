<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\ContactForm;

use App\Domain\ContactForm\Event\ContactFormSubmittedEvent;
use App\Domain\SharedKernel\Event\DomainEventInterface;
use App\Tests\Presentation\Api\BaseTest;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Event\SendMessageToTransportsEvent;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Contrat de `POST /api/util/send-mail` de service_identity, repris sous `/api/community/send-mail`.
 *
 * Le message n'est conservé nulle part : ces tests lisent ce qui part dans l'outbox (`$sent`).
 */
final class ContactFormTest extends BaseTest
{
    protected const string URL_API_OPE = self::URL_API . 'community/send-mail';

    private const array VALID_MESSAGE = [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'subject' => 'Une question',
        'message' => 'Bonjour, une question sur le site.',
    ];

    /** @var list<DomainEventInterface> */
    private array $sent = [];

    protected function seedTestData(): void
    {
        $dispatcher = self::getContainer()->get(EventDispatcherInterface::class);
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        $dispatcher->addListener(SendMessageToTransportsEvent::class, function (SendMessageToTransportsEvent $event): void {
            $message = $event->getEnvelope()->getMessage();

            if ($message instanceof DomainEventInterface) {
                $this->sent[] = $message;
            }
        });
    }

    /**
     * Le formulaire ne demande aucun compte, et ne rend rien : le message part dans l'outbox.
     */
    public function testSendMailWithoutAccount(): void
    {
        $this->accepted(['json' => self::VALID_MESSAGE]);

        self::assertSame(self::VALID_MESSAGE, $this->sentMessage());
        self::assertEqualsWithDelta(time(), $this->sent[0]->occurredOn()->getTimestamp(), 5);
    }

    public function testSendMailAsAMember(): void
    {
        $this->accepted(['json' => self::VALID_MESSAGE, 'auth_bearer' => $this->getToken('user_member')]);

        self::assertSame(self::VALID_MESSAGE, $this->sentMessage());
    }

    public static function provideMessages(): Generator
    {
        yield 'Spaces around the texts' => [
            ['name' => ' Ada ', 'email' => ' ada@example.com ', 'subject' => ' Une question ', 'message' => "\n Bonjour à tous \n"],
            ['name' => 'Ada', 'subject' => 'Une question', 'message' => 'Bonjour à tous'],
        ];
        $shortest = ['name' => 'Al', 'subject' => 'Aide!', 'message' => 'abcdefghij'];
        yield 'Shortest texts' => [$shortest, $shortest];
        // Deux octets par caractère : les bornes comptent des caractères.
        $longest = [
            'name' => str_repeat('é', 50),
            'email' => str_repeat('a', 60) . '@' . str_repeat('b', 35) . '.com',
            'subject' => str_repeat('é', 100),
            'message' => str_repeat('é', 1000),
        ];
        yield 'Longest texts, with accents' => [$longest, $longest];
        yield 'Longest texts, with spaces around' => [array_map(static fn (string $text): string => ' ' . $text . "\n", $longest), $longest];
        $rich = ['name' => '<b>Ada</b> 👋', 'message' => "Line one\r\n\tLine <i>two</i> 👋"];
        yield 'Several lines, markup and emoji' => [$rich, $rich];
        yield 'Alias and subdomain' => [['email' => 'Ada.L+web@sub.example.co.uk'], ['email' => 'Ada.L+web@sub.example.co.uk']];
        // Le client ne choisit pas le destinataire.
        yield 'Unknown fields' => [['to' => 'somebody@example.com', 'recipient' => 'somebody@example.com'], []];
    }

    /**
     * @param array<string, string> $payload
     * @param array<string, string> $expected
     */
    #[DataProvider('provideMessages')]
    public function testTheMessageIsSentAsWritten(array $payload, array $expected): void
    {
        $this->accepted(['json' => $payload + self::VALID_MESSAGE]);

        self::assertSame(array_replace(self::VALID_MESSAGE, $expected), $this->sentMessage());
    }

    public static function provideRefusedMessages(): Generator
    {
        $invalidEmail = 'email: This value is not a valid email address.';

        yield 'Every field at once' => [
            ['name' => 'A', 'email' => 'x', 'subject' => 'x', 'message' => 'x'],
            "name: The name must be at least 2 characters long.\nemail: This value is not a valid email address.\nsubject: The subject must be at least 5 characters long.\nmessage: The message must be at least 10 characters long.",
        ];
        yield 'Name too long' => [['name' => str_repeat('é', 51)], 'name: The name must be at most 50 characters long.'];
        yield 'Subject too long' => [['subject' => str_repeat('é', 101)], 'subject: The subject must be at most 100 characters long.'];
        yield 'Message too long' => [['message' => str_repeat('é', 1001)], 'message: The message must be at most 1000 characters long.'];
        yield 'Email too long' => [['email' => str_repeat('a', 60) . '@' . str_repeat('b', 36) . '.com'], 'email: The email must be at most 100 characters long.'];
        yield 'Empty email' => [['email' => ''], 'email: This value should not be blank.'];
        yield 'Email without a domain name' => [['email' => 'ada@localhost'], $invalidEmail];
        yield 'Two emails' => [['email' => 'ada@example.com,bob@example.com'], $invalidEmail];
        yield 'Email with a name' => [['email' => 'Ada <ada@example.com>'], $invalidEmail];
        yield 'Email with a second line' => [['email' => "ada@example.com\nBcc: bob@example.com"], $invalidEmail];
        // Acceptés par le DTO, refusés par le Domain, plus strict.
        yield 'Email with two dots in a row' => [['email' => 'ada..l@example.com'], 'The email is not valid.'];
        yield 'Email whose name is too long' => [['email' => str_repeat('a', 65) . '@example.com'], 'The email is not valid.'];
        yield 'Blank name' => [['name' => '     '], "name: This value should not be blank.\nname: The name must be at least 2 characters long."];
        yield 'Blank subject' => [['subject' => '      '], "subject: This value should not be blank.\nsubject: The subject must be at least 5 characters long."];
        yield 'Blank message' => [['message' => str_repeat(' ', 12)], "message: This value should not be blank.\nmessage: The message must be at least 10 characters long."];
        yield 'Blank email' => [['email' => '  '], "email: This value should not be blank.\nemail: This value is not a valid email address."];
        yield 'Name too short without its spaces' => [['name' => ' A '], 'name: The name must be at least 2 characters long.'];
        yield 'Subject too short without its spaces' => [['subject' => ' abcd '], 'subject: The subject must be at least 5 characters long.'];
        yield 'Message too short without its spaces' => [['message' => ' abcdefghi '], 'message: The message must be at least 10 characters long.'];
        // Le nom et l'objet iront dans les en-têtes de l'e-mail.
        yield 'Name on two lines' => [['name' => "Ada\r\nBcc: bob@example.com"], 'The name must fit on one line.'];
        yield 'Subject on two lines' => [['subject' => "Une question\nBcc: bob@example.com"], 'The subject must fit on one line.'];
        yield 'Control character' => [['name' => "Ada\0"], 'A text cannot contain control characters.'];
    }

    /**
     * @param array<string, string> $payload
     */
    #[DataProvider('provideRefusedMessages')]
    public function testAnInvalidMessageIsRefused(array $payload, string $message): void
    {
        $this->refused(['json' => $payload + self::VALID_MESSAGE], Response::HTTP_UNPROCESSABLE_ENTITY, $message);
    }

    public static function provideFrenchRefusals(): Generator
    {
        yield 'By the form' => [
            ['name' => 'A', 'email' => 'x', 'subject' => 'x', 'message' => 'x'],
            "name: Le nom doit contenir au moins 2 caractères.\nemail: Cette valeur n'est pas une adresse email valide.\nsubject: Le sujet doit faire au moins 5 caractères.\nmessage: Le message doit contenir au moins 10 caractères.",
        ];
        yield 'By the domain, name' => [['name' => "Ada\nBob"], 'Le nom doit tenir sur une seule ligne.'];
        yield 'By the domain, subject' => [['subject' => "Une\nquestion"], 'Le sujet doit tenir sur une seule ligne.'];
        yield 'By the domain, email' => [['email' => 'ada..l@example.com'], "L'adresse e-mail n'est pas valide."];
    }

    /**
     * @param array<string, string> $payload
     */
    #[DataProvider('provideFrenchRefusals')]
    public function testARefusalIsExplainedInTheRequestedLanguage(array $payload, string $message): void
    {
        $this->refused([
            'headers' => ['Accept-Language' => 'fr-FR,fr;q=0.9'],
            'json' => $payload + self::VALID_MESSAGE,
        ], Response::HTTP_UNPROCESSABLE_ENTITY, $message);
    }

    public static function provideUnreadableBodies(): Generator
    {
        $blank = "name: This value should not be blank.\nemail: This value should not be blank.\nsubject: This value should not be blank.\nmessage: This value should not be blank.";

        yield 'No field' => ['{}', Response::HTTP_UNPROCESSABLE_ENTITY, $blank];
        yield 'Broken JSON' => ['{"name":', Response::HTTP_BAD_REQUEST, null];
        yield 'Nothing' => ['', Response::HTTP_BAD_REQUEST, null];
        yield 'Not UTF-8' => ["{\"name\": \"\xE9ric\"}", Response::HTTP_BAD_REQUEST, null];
        yield 'Null' => ['{"name": null}', Response::HTTP_BAD_REQUEST, null];
        yield 'A number' => ['{"name": 12}', Response::HTTP_BAD_REQUEST, null];
        yield 'A list' => ['{"name": ["Ada"]}', Response::HTTP_BAD_REQUEST, null];
    }

    #[DataProvider('provideUnreadableBodies')]
    public function testAnUnreadableBodyIsRefused(string $body, int $code, ?string $message): void
    {
        $this->refused(['headers' => ['Content-Type' => 'application/json'], 'body' => $body], $code, $message);
    }

    public function testAnotherContentTypeIsRefused(): void
    {
        $this->refused([
            'headers' => ['Content-Type' => 'application/x-www-form-urlencoded'],
            'body' => http_build_query(self::VALID_MESSAGE),
        ], Response::HTTP_UNSUPPORTED_MEDIA_TYPE);
    }

    public function testAnExpiredTokenIsRefusedEvenHere(): void
    {
        $this->refused(['json' => self::VALID_MESSAGE, 'auth_bearer' => $this->getToken('user_member', time() - 60)], Response::HTTP_UNAUTHORIZED);
    }

    public function testNothingCanBeReadBack(): void
    {
        $this->refused([], Response::HTTP_METHOD_NOT_ALLOWED, method: Request::METHOD_GET);
    }

    // ------------------------------------------------------------------ outils

    /**
     * @param array<string, mixed> $options
     */
    private function accepted(array $options): void
    {
        $response = $this->request(Request::METHOD_POST, self::URL_API_OPE, $options);

        self::assertInstanceOf(ResponseInterface::class, $response);
        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode(), $response->getContent(false));
        self::assertSame('', $response->getContent());
    }

    /**
     * Un refus n'envoie rien.
     *
     * @param array<string, mixed> $options
     */
    private function refused(array $options, int $code, ?string $message = null, string $method = Request::METHOD_POST): void
    {
        $response = $this->request($method, self::URL_API_OPE, $options);

        self::assertInstanceOf(ResponseInterface::class, $response);
        self::assertSame($code, $response->getStatusCode(), $response->getContent(false));
        self::assertSame([], $this->sent);

        if (null !== $message) {
            self::assertSame($message, $response->toArray(false)['detail'] ?? null);
        }
    }

    /**
     * Le seul message parti, dans la forme du formulaire.
     *
     * @return array<string, string>
     */
    private function sentMessage(): array
    {
        self::assertCount(1, $this->sent);
        $event = $this->sent[0];
        self::assertInstanceOf(ContactFormSubmittedEvent::class, $event);

        return [
            'name' => $event->getSenderName()->toString(),
            'email' => $event->getSenderEmail()->toString(),
            'subject' => $event->getSubject()->toString(),
            'message' => $event->getBody()->toString(),
        ];
    }
}
