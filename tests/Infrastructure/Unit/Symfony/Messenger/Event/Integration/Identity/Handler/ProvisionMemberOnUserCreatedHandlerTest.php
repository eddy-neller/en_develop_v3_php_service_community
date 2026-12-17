<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Symfony\Messenger\Event\Integration\Identity\Handler;

use App\Application\Member\UseCase\Command\ProvisionMember\ProvisionMemberCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Application\Shared\CQRS\Command\CommandInterface;
use App\Infrastructure\Symfony\Messenger\Event\Inbox\ProcessedEventLedgerInterface;
use App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Handler\ProvisionMemberOnUserCreatedHandler;
use App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Message\UserAccountCreatedIntegrationEvent;
use App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Message\UserCreatedByAdminIntegrationEvent;
use App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Message\UserRegisteredIntegrationEvent;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ProvisionMemberOnUserCreatedHandlerTest extends TestCase
{
    private const string EVENT_ID = '0123456789abcdef0123456789abcdef';

    private const string ACCOUNT_ID = '550e8400-e29b-41d4-a716-446655440011';

    private CommandBusInterface&MockObject $commandBus;

    private ProcessedEventLedgerInterface&MockObject $ledger;

    private ProvisionMemberOnUserCreatedHandler $handler;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->ledger = $this->createMock(ProcessedEventLedgerInterface::class);

        $this->handler = new ProvisionMemberOnUserCreatedHandler($this->commandBus, $this->ledger);
    }

    /**
     * Les deux types du contrat declenchent la meme commande, pseudo et instant compris.
     */
    #[DataProvider('creationEvents')]
    public function testItTranslatesTheEventIntoAProvisioningCommand(string $method, UserAccountCreatedIntegrationEvent $event): void
    {
        $this->theLedgerRunsTheEffect();
        $this->expectTheCommandToBeDispatched('venom');

        $this->handler->{$method}($event);
    }

    /**
     * @return iterable<string, array{string, UserAccountCreatedIntegrationEvent}>
     */
    public static function creationEvents(): iterable
    {
        yield 'inscription' => ['onUserRegistered', new UserRegisteredIntegrationEvent(
            self::EVENT_ID,
            self::ACCOUNT_ID,
            new DateTimeImmutable('2026-09-15T12:00:00+00:00'),
            'venom',
        )];

        yield 'creation admin' => ['onUserCreatedByAdmin', new UserCreatedByAdminIntegrationEvent(
            self::EVENT_ID,
            self::ACCOUNT_ID,
            new DateTimeImmutable('2026-09-15T12:00:00+00:00'),
            'venom',
        )];
    }

    public function testItTransmitsAMissingUsernameAsNull(): void
    {
        $this->theLedgerRunsTheEffect();
        $this->expectTheCommandToBeDispatched(null);

        $this->handler->onUserRegistered(new UserRegisteredIntegrationEvent(
            self::EVENT_ID,
            self::ACCOUNT_ID,
            new DateTimeImmutable('2026-09-15T12:00:00+00:00'),
        ));
    }

    /** Livraison au-moins-une-fois : un evenement deja traite ne doit rien declencher. */
    public function testItSkipsAnEventItHasAlreadyProcessed(): void
    {
        // `once()` n'execute pas l'effet : c'est ce que fait l'inbox sur un evenement deja traite.
        $this->ledger->expects($this->once())->method('once')
            ->with(self::EVENT_ID, ProvisionMemberOnUserCreatedHandler::class);
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->handler->onUserRegistered($this->anEvent());
    }

    /** L'echec doit atteindre `once()`, qui ne marque alors rien : le message sera rejoue. */
    public function testItLetsACommandFailureThrough(): void
    {
        $this->theLedgerRunsTheEffect();
        $this->commandBus->expects($this->once())->method('dispatch')
            ->willThrowException(new RuntimeException('postgres indisponible'));

        $this->expectException(RuntimeException::class);

        $this->handler->onUserRegistered($this->anEvent());
    }

    /** L'inbox laisse passer l'evenement : elle execute l'effet qu'on lui confie. */
    private function theLedgerRunsTheEffect(): void
    {
        $this->ledger->expects($this->once())->method('once')
            ->with(self::EVENT_ID, ProvisionMemberOnUserCreatedHandler::class)
            ->willReturnCallback(static function (string $eventId, string $handler, callable $effect): void {
                $effect();
            });
    }

    private function expectTheCommandToBeDispatched(?string $username): void
    {
        $this->commandBus->expects($this->once())->method('dispatch')
            ->willReturnCallback(function (CommandInterface $command) use ($username): null {
                self::assertInstanceOf(ProvisionMemberCommand::class, $command);
                self::assertSame(self::ACCOUNT_ID, $command->userAccountId);
                self::assertSame($username, $command->username);
                self::assertSame('2026-09-15T12:00:00+00:00', $command->occurredAt);

                return null;
            });
    }

    private function anEvent(): UserRegisteredIntegrationEvent
    {
        return new UserRegisteredIntegrationEvent(
            self::EVENT_ID,
            self::ACCOUNT_ID,
            new DateTimeImmutable('2026-09-15T12:00:00+00:00'),
            'venom',
        );
    }
}
