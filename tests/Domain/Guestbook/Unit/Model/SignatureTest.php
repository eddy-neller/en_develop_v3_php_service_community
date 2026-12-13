<?php

declare(strict_types=1);

namespace App\Tests\Domain\Guestbook\Unit\Model;

use App\Domain\Guestbook\Event\SignatureDeletedEvent;
use App\Domain\Guestbook\Event\SignatureModeratedEvent;
use App\Domain\Guestbook\Event\SignaturePostedEvent;
use App\Domain\Guestbook\Model\Signature;
use App\Domain\Guestbook\ValueObject\SignatureAuthor;
use App\Domain\Guestbook\ValueObject\SignatureId;
use App\Domain\Guestbook\ValueObject\SignatureMessage;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class SignatureTest extends TestCase
{
    private const string SIGNATURE_ID = '550e8400-e29b-41d4-a716-446655440000';

    public function testPostCreatesTheSignature(): void
    {
        $now = new DateTimeImmutable('2025-01-01 10:00:00');

        $signature = Signature::post(
            id: SignatureId::fromString(self::SIGNATURE_ID),
            author: SignatureAuthor::fromString('Eddy'),
            message: SignatureMessage::fromString('Bravo pour le site'),
            now: $now,
        );

        $this->assertTrue($signature->getId()->equals(SignatureId::fromString(self::SIGNATURE_ID)));
        $this->assertSame('Eddy', $signature->getAuthor()->toString());
        $this->assertSame('Bravo pour le site', $signature->getMessage()->toString());
        $this->assertSame($now, $signature->getCreatedAt());
        $this->assertSame($now, $signature->getUpdatedAt());
    }

    public function testPostRecordsSignaturePostedEvent(): void
    {
        $now = new DateTimeImmutable('2025-01-01 10:00:00');

        $events = $this->postSignature($now)->getDomainEvents();

        $this->assertCount(1, $events);
        $this->assertInstanceOf(SignaturePostedEvent::class, $events[0]);
        $this->assertTrue($events[0]->getSignatureId()->equals(SignatureId::fromString(self::SIGNATURE_ID)));
        $this->assertSame(self::SIGNATURE_ID, $events[0]->aggregateId());
        $this->assertSame($now, $events[0]->occurredOn());
        $this->assertSame('community.guestbook.signature.posted', $events[0]->eventName());
    }

    public function testReconstituteRestoresStateWithoutEvents(): void
    {
        $createdAt = new DateTimeImmutable('2025-01-01 10:00:00');
        $updatedAt = new DateTimeImmutable('2025-01-02 10:00:00');

        $signature = Signature::reconstitute(
            id: SignatureId::fromString(self::SIGNATURE_ID),
            author: SignatureAuthor::fromString('Eddy'),
            message: SignatureMessage::fromString('Bravo pour le site'),
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );

        $this->assertSame('Eddy', $signature->getAuthor()->toString());
        $this->assertSame($createdAt, $signature->getCreatedAt());
        $this->assertSame($updatedAt, $signature->getUpdatedAt());
        $this->assertSame([], $signature->getDomainEvents());
    }

    public function testModerateUpdatesAuthorMessageAndUpdatedAt(): void
    {
        $createdAt = new DateTimeImmutable('2025-01-01 10:00:00');
        $now = new DateTimeImmutable('2025-02-01 10:00:00');
        $signature = $this->postSignature($createdAt);
        $signature->clearDomainEvents();

        $signature->moderate(SignatureAuthor::fromString('Edouard'), SignatureMessage::fromString('Message corrigé'), $now);

        $this->assertSame('Edouard', $signature->getAuthor()->toString());
        $this->assertSame('Message corrigé', $signature->getMessage()->toString());
        $this->assertSame($createdAt, $signature->getCreatedAt());
        $this->assertSame($now, $signature->getUpdatedAt());

        $events = $signature->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(SignatureModeratedEvent::class, $events[0]);
        $this->assertSame($now, $events[0]->occurredOn());
        $this->assertSame('community.guestbook.signature.moderated', $events[0]->eventName());
    }

    public function testModerateKeepsAnOmittedField(): void
    {
        $signature = $this->postSignature(new DateTimeImmutable('2025-01-01 10:00:00'));

        $signature->moderate(null, SignatureMessage::fromString('Message corrigé'), new DateTimeImmutable('2025-02-01 10:00:00'));

        $this->assertSame('Eddy', $signature->getAuthor()->toString());
        $this->assertSame('Message corrigé', $signature->getMessage()->toString());
    }

    public function testModerateWithoutChangeRecordsNothing(): void
    {
        $createdAt = new DateTimeImmutable('2025-01-01 10:00:00');
        $signature = $this->postSignature($createdAt);
        $signature->clearDomainEvents();

        $signature->moderate(SignatureAuthor::fromString('Eddy'), null, new DateTimeImmutable('2025-02-01 10:00:00'));

        $this->assertSame($createdAt, $signature->getUpdatedAt());
        $this->assertSame([], $signature->getDomainEvents());
    }

    public function testDeleteRecordsSignatureDeletedEvent(): void
    {
        $now = new DateTimeImmutable('2025-02-01 10:00:00');
        $signature = $this->postSignature(new DateTimeImmutable('2025-01-01 10:00:00'));
        $signature->clearDomainEvents();

        $signature->delete($now);

        $events = $signature->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(SignatureDeletedEvent::class, $events[0]);
        $this->assertTrue($events[0]->getSignatureId()->equals(SignatureId::fromString(self::SIGNATURE_ID)));
        $this->assertSame($now, $events[0]->occurredOn());
        $this->assertSame('community.guestbook.signature.deleted', $events[0]->eventName());
    }

    private function postSignature(DateTimeImmutable $now): Signature
    {
        return Signature::post(
            id: SignatureId::fromString(self::SIGNATURE_ID),
            author: SignatureAuthor::fromString('Eddy'),
            message: SignatureMessage::fromString('Bravo pour le site'),
            now: $now,
        );
    }
}
