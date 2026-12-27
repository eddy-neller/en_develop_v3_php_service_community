<?php

declare(strict_types=1);

namespace App\Application\Contact\UseCase\Query\DisplayListContact;

use App\Application\Contact\Port\ContactMemberDirectoryInterface;
use App\Application\Contact\Port\ContactRepositoryInterface;
use App\Application\Contact\ReadModel\ContactItem;
use App\Application\Contact\ReadModel\ContactList;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Application\Shared\ReadModel\Pagination;
use App\Domain\Contact\Exception\InvalidContactStatusException;
use App\Domain\Contact\Model\Contact;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Domain\Contact\ValueObject\MemberId;
use LogicException;

/**
 * Les membres de toute la page sont lus en un seul appel à l'annuaire.
 */
final readonly class DisplayListContactQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private ContactRepositoryInterface $repository,
        private ContactMemberDirectoryInterface $members,
    ) {
    }

    public function handle(DisplayListContactQuery $query): ContactList
    {
        $memberId = MemberId::fromString($query->memberId);
        $pagination = Pagination::fromRaw($query->page, $query->itemsPerPage);
        $statuses = array_map(
            static fn (string $state): ContactStatus => ContactStatus::tryFrom($state) ?? throw InvalidContactStatusException::forValue($state),
            $query->states,
        );

        $result = match ($query->box) {
            DisplayListContactQuery::BOX_CONTACTS => $this->repository->listAcceptedOf($memberId, $pagination->page, $pagination->itemsPerPage),
            DisplayListContactQuery::BOX_RECEIVED => $this->repository->listReceivedBy($memberId, $statuses, $pagination->page, $pagination->itemsPerPage),
            DisplayListContactQuery::BOX_SENT => $this->repository->listSentBy($memberId, $this->sentStatuses($statuses), $pagination->page, $pagination->itemsPerPage),
            default => throw new LogicException(sprintf('Unknown contact box "%s".', $query->box)),
        };

        $memberIds = [];
        foreach ($result['items'] as $contact) {
            $memberIds[] = $contact->getRequesterId();
            $memberIds[] = $contact->getRecipientId();
        }

        $members = $this->members->findByIds($memberIds);

        return new ContactList(
            items: array_map(
                static fn (Contact $contact): ContactItem => ContactItem::fromContact($contact, $members, $memberId),
                $result['items'],
            ),
            totalItems: $result['totalItems'],
            totalPages: $result['totalPages'],
        );
    }

    /**
     * Pour l'auteur, ignorée ou en attente, c'est la même demande (`Contact::statusSeenBy()`) :
     * chercher l'une rend aussi l'autre, sinon le filtre trahirait celles qu'on a ignorées.
     *
     * @param list<ContactStatus> $statuses
     *
     * @return list<ContactStatus>
     */
    private function sentStatuses(array $statuses): array
    {
        $open = [ContactStatus::Asked, ContactStatus::Ignored];
        $others = array_values(array_filter($statuses, static fn (ContactStatus $status): bool => !in_array($status, $open, true)));

        return count($others) === count($statuses) ? $statuses : [...$open, ...$others];
    }
}
