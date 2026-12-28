<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Guestbook;

use App\Application\Guestbook\Port\SignatureRepositoryInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Guestbook\Model\Signature;
use App\Domain\Guestbook\ValueObject\SignatureAuthor;
use App\Domain\Guestbook\ValueObject\SignatureId;
use App\Domain\Guestbook\ValueObject\SignatureMessage;
use DateTimeImmutable;

/**
 * Sept signatures, une par jour : la plus ancienne est l'ancre des tests d'item, la plus récente
 * ouvre la liste par défaut.
 */
final readonly class SignatureTestDataSeeder
{
    public const string ANCHOR_ID = '6a2f41a3-c54c-4b4c-9b31-0d1e3b8a5f00';

    public const string ANCHOR_AUTHOR = 'auteur 1';

    public const string ANCHOR_MESSAGE = 'Message de la signature 1';

    public const string ANCHOR_DATE = '2025-01-01 10:00:00';

    public const string NEWEST_AUTHOR = 'auteur 7';

    public const int COUNT = 7;

    public function __construct(
        private SignatureRepositoryInterface $signatures,
        private TransactionalInterface $transactional,
    ) {
    }

    public function seed(): void
    {
        $this->transactional->transactional(function (): void {
            for ($index = 1; $index <= self::COUNT; ++$index) {
                $createdAt = new DateTimeImmutable(sprintf('2025-01-%02d 10:00:00', $index));

                $this->signatures->add(Signature::reconstitute(
                    id: 1 === $index ? SignatureId::fromString(self::ANCHOR_ID) : $this->signatures->nextIdentity(),
                    author: SignatureAuthor::fromString('auteur ' . $index),
                    message: SignatureMessage::fromString('Message de la signature ' . $index),
                    createdAt: $createdAt,
                    updatedAt: $createdAt,
                ));
            }
        });
    }
}
