<?php

declare(strict_types=1);

namespace App\Application\Contact\UseCase\Command\RequestContact;

use App\Application\Contact\Port\ContactMemberDirectoryInterface;
use App\Application\Contact\Port\ContactRepositoryInterface;
use App\Application\Contact\ReadModel\ContactItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Contact\Exception\DeletedRequesterException;
use App\Domain\Contact\Exception\UnknownContactMemberException;
use App\Domain\Contact\Model\Contact;
use App\Domain\Contact\ValueObject\MemberId;

/**
 * Les deux membres sont verrouillés avant toute lecture qui décide : la demande qui les lie déjà et
 * les nombres de contacts et de demandes de l'auteur sont lus sous verrou, et `Contact::request()` tranche.
 *
 * Le destinataire doit être un membre connu ici, l'auteur non : il vit chez `service_identity`, et le
 * membre qui vient de s'inscrire peut demander avant que son inscription soit arrivée par le bus. Un
 * auteur supprimé, lui, est refusé : son jeton survit quelques minutes à son compte.
 */
final readonly class RequestContactCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ContactRepositoryInterface $repository,
        private ContactMemberDirectoryInterface $members,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(RequestContactCommand $command): ContactItem
    {
        $requesterId = MemberId::fromString($command->requesterId);
        $recipientId = MemberId::fromString($command->recipientId);

        return $this->transactional->transactional(function () use ($requesterId, $recipientId): ContactItem {
            $this->repository->lockMembers($requesterId, $recipientId);

            if ($this->members->isDeleted($requesterId)) {
                throw DeletedRequesterException::create();
            }

            $contact = Contact::request(
                id: $this->repository->nextIdentity(),
                requesterId: $requesterId,
                recipientId: $recipientId,
                existing: $this->repository->findBetween($requesterId, $recipientId),
                requesterAcceptedContacts: $this->repository->countAcceptedOf($requesterId),
                requesterSentRequests: $this->repository->countUnacceptedSentBy($requesterId),
                now: $this->clock->now(),
            );

            $members = $this->members->findByIds([$requesterId, $recipientId]);

            if (!isset($members[$recipientId->toString()])) {
                throw UnknownContactMemberException::create();
            }

            $this->repository->add($contact);
            $this->eventBus->publishAll($contact->releaseEvents());

            return ContactItem::fromContact($contact, $members, $requesterId);
        });
    }
}
