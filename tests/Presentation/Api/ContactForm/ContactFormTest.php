<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\ContactForm;

use App\Tests\Presentation\Api\BaseTest;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;

/**
 * Contrat de `POST /api/util/send-mail` de service_identity, repris sous `/api/community/send-mail`.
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

    protected function seedTestData(): void
    {
    }

    /**
     * Le formulaire ne demande aucun compte, et ne rend rien : le message part dans l'outbox.
     */
    public function testSendMailWithoutAccount(): void
    {
        $response = $this->request(Request::METHOD_POST, self::URL_API_OPE, ['json' => self::VALID_MESSAGE]);

        $this->assertSame(Response::HTTP_NO_CONTENT, $response?->getStatusCode());
        $this->assertSame('', $response->getContent());
    }

    public static function provideSendMailException(): Generator
    {
        yield 'Empty' => [
            ['json' => []],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'name: This value should not be blank.',
        ];
        yield 'Name too short' => [
            ['json' => ['name' => 'A'] + self::VALID_MESSAGE],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'name: The name must be at least 2 characters long.',
        ];
        yield 'Name too long' => [
            ['json' => ['name' => str_repeat('a', 51)] + self::VALID_MESSAGE],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'name: The name must be at most 50 characters long.',
        ];
        yield 'Invalid email' => [
            ['json' => ['email' => 'not-an-email'] + self::VALID_MESSAGE],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'email: This value is not a valid email address.',
        ];
        yield 'Subject too short' => [
            ['json' => ['subject' => 'Hey'] + self::VALID_MESSAGE],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'subject: The subject must be at least 5 characters long.',
        ];
        yield 'Message too short' => [
            ['json' => ['message' => 'Bonjour'] + self::VALID_MESSAGE],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'message: The message must be at least 10 characters long.',
        ];
        yield 'Message too long' => [
            ['json' => ['message' => str_repeat('a', 1001)] + self::VALID_MESSAGE],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'message: The message must be at most 1000 characters long.',
        ];
        // La longueur est vérifiée avant le trim par le DTO : c'est le Domain qui refuse un nom
        // fait d'espaces.
        yield 'Blank name' => [
            ['json' => ['name' => '     '] + self::VALID_MESSAGE],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'The name cannot be empty.',
        ];
        yield 'Name is not a string' => [
            ['json' => ['name' => ['Ada']] + self::VALID_MESSAGE],
            Response::HTTP_BAD_REQUEST,
            null,
        ];
    }

    #[DataProvider('provideSendMailException')]
    public function testSendMailException(array $options, int $code, ?string $message): void
    {
        $this->testException(Request::METHOD_POST, self::URL_API_OPE, $options, [
            'class' => ClientExceptionInterface::class,
            'code' => $code,
            'message' => $message,
        ]);
    }
}
