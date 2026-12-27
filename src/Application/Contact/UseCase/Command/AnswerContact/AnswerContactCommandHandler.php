<?php

declare(strict_types=1);

namespace App\Application\Contact\UseCase\Command\AnswerContact;

use App\Application\Contact\Port\ContactMemberDirectoryInterface;
use App\Application\Contact\Port\ContactRepositoryInterface;
use App\Application\Contact\ReadModel\ContactItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Contact\Exception\ContactNotFoundException;
use App\Domain\Contact\Exception\InvalidContactAnswerException;
use App\Domain\Contact\Model\Contact;
use App\Domain\Contact\ValueObject\ContactId;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Domain\Contact\ValueObject\MemberId;

/**
 * La demande est relue sous verrou : deux réponses simultanées se suivent, et la seconde trouve la
 * première déjà donnée (`Contact::answer()`). Les deux membres sont verrouillés ensuite : leurs
 * contacts acceptés, que la limite compte, ne changent plus jusqu'au commit.
 */
final readonly class AnswerContactCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ContactRepositoryInterface $repository,
        private ContactMemberDirectoryInterface $members,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(AnswerContactCommand $command): ContactItem
    {
        $contactId = ContactId::fromString($command->contactId);
        $memberId = MemberId::fromString($command->memberId);
        $answer = ContactStatus::tryFrom($command->answer) ?? throw InvalidContactAnswerException::create();

        $contact = $this->transactional->transactional(function () use ($contactId, $memberId, $answer): Contact {
            $contact = $this->repository->findByIdForUpdate($contactId) ?? throw new ContactNotFoundException();

            $this->repository->lockMembers($contact->getRequesterId(), $contact->getRecipientId());

            $contact->answer(
                member: $memberId,
                answer: $answer,
                recipientAcceptedContacts: $this->repository->countAcceptedOf($contact->getRecipientId()),
                requesterAcceptedContacts: $this->repository->countAcceptedOf($contact->getRequesterId()),
                now: $this->clock->now(),
            );

            $this->repository->save($contact);
            $this->eventBus->publishAll($contact->releaseEvents());

            return $contact;
        });

        return ContactItem::fromContact($contact, $this->members->findByIds([$contact->getRequesterId(), $contact->getRecipientId()]), $memberId);
    }
}
