<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\ContactForm\UseCase\Command;

use App\Application\ContactForm\Port\ContactFormMessageIdGeneratorInterface;
use App\Application\ContactForm\UseCase\Command\SubmitContactForm\SubmitContactFormCommand;
use App\Application\ContactForm\UseCase\Command\SubmitContactForm\SubmitContactFormCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\ContactForm\Event\ContactFormSubmittedEvent;
use App\Domain\ContactForm\Exception\InvalidSenderEmailException;
use App\Domain\ContactForm\ValueObject\ContactFormMessageId;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class SubmitContactFormTest extends TestCase
{
    private const string MESSAGE_ID = '550e8400-e29b-41d4-a716-446655440000';

    private ContactFormMessageIdGeneratorInterface&MockObject $idGenerator;

    private ClockInterface&MockObject $clock;

    private TransactionalInterface&MockObject $transactional;

    private DomainEventBusInterface&MockObject $eventBus;

    private SubmitContactFormCommandHandler $handler;

    protected function setUp(): void
    {
        $this->idGenerator = $this->createMock(ContactFormMessageIdGeneratorInterface::class);
        $this->clock = $this->createMock(ClockInterface::class);
        $this->transactional = $this->createMock(TransactionalInterface::class);
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);

        $this->handler = new SubmitContactFormCommandHandler(
            $this->idGenerator,
            $this->clock,
            $this->transactional,
            $this->eventBus,
        );
    }

    public function testHandlePublishesTheSubmittedMessageInATransaction(): void
    {
        $now = new DateTimeImmutable('2026-12-22 10:00:00');

        $this->idGenerator->expects($this->once())
            ->method('nextIdentity')
            ->willReturn(ContactFormMessageId::fromString(self::MESSAGE_ID));
        $this->clock->expects($this->once())
            ->method('now')
            ->willReturn($now);
        $this->transactional->expects($this->once())
            ->method('transactional')
            ->willReturnCallback(static fn (callable $callback) => $callback());
        $this->eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events)
                && $events[0] instanceof ContactFormSubmittedEvent
                && self::MESSAGE_ID === $events[0]->aggregateId()
                && 'Ada Lovelace' === $events[0]->getSenderName()->toString()
                && 'ada@example.com' === $events[0]->getSenderEmail()->toString()
                && 'Une question' === $events[0]->getSubject()->toString()
                && 'Bonjour, une question sur le site.' === $events[0]->getBody()->toString()
                && $now === $events[0]->occurredOn()));

        $this->handler->handle(new SubmitContactFormCommand(
            name: '  Ada Lovelace ',
            email: 'ada@example.com',
            subject: 'Une question',
            message: 'Bonjour, une question sur le site.',
        ));
    }

    public function testHandleRejectsAnInvalidEmailBeforeTheTransaction(): void
    {
        $this->idGenerator->expects($this->once())
            ->method('nextIdentity')
            ->willReturn(ContactFormMessageId::fromString(self::MESSAGE_ID));
        $this->transactional->expects($this->never())->method('transactional');
        $this->clock->expects($this->never())->method('now');
        $this->eventBus->expects($this->never())->method('publishAll');

        $this->expectException(InvalidSenderEmailException::class);
        $this->expectExceptionMessage('The email is not valid.');

        $this->handler->handle(new SubmitContactFormCommand(
            name: 'Ada Lovelace',
            email: 'not-an-email',
            subject: 'Une question',
            message: 'Bonjour, une question sur le site.',
        ));
    }
}
