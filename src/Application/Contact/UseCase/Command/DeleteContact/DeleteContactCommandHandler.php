<?php

declare(strict_types=1);

namespace App\Application\Contact\UseCase\Command\DeleteContact;

use App\Application\Contact\Port\ContactRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Contact\Exception\ContactNotFoundException;
use App\Domain\Contact\ValueObject\ContactId;
use App\Domain\Contact\ValueObject\MemberId;

/**
 * La demande est relue sous verrou : une réponse arrivée entre-temps est vue avant de décider qui
 * peut la retirer (`Contact::assertRemovableBy()`).
 */
final readonly class DeleteContactCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ContactRepositoryInterface $repository,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(DeleteContactCommand $command): void
    {
        $contactId = ContactId::fromString($command->contactId);
        $memberId = MemberId::fromString($command->memberId);

        $this->transactional->transactional(function () use ($contactId, $memberId): void {
            $contact = $this->repository->findByIdForUpdate($contactId) ?? throw new ContactNotFoundException();

            $contact->assertRemovableBy($memberId);
            $contact->delete($this->clock->now());

            $this->repository->delete($contact);
            $this->eventBus->publishAll($contact->releaseEvents());
        });
    }
}
