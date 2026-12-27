<?php

declare(strict_types=1);

namespace App\Application\Contact\UseCase\Query\DisplayContact;

use App\Application\Contact\Port\ContactMemberDirectoryInterface;
use App\Application\Contact\Port\ContactRepositoryInterface;
use App\Application\Contact\ReadModel\ContactItem;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\Contact\Exception\ContactNotFoundException;
use App\Domain\Contact\ValueObject\ContactId;
use App\Domain\Contact\ValueObject\MemberId;

final readonly class DisplayContactQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private ContactRepositoryInterface $repository,
        private ContactMemberDirectoryInterface $members,
    ) {
    }

    public function handle(DisplayContactQuery $query): ContactItem
    {
        $contact = $this->repository->findById(ContactId::fromString($query->contactId)) ?? throw new ContactNotFoundException();

        $viewerId = MemberId::fromString($query->viewerId);
        $contact->assertVisibleTo($viewerId);

        return ContactItem::fromContact($contact, $this->members->findByIds([$contact->getRequesterId(), $contact->getRecipientId()]), $viewerId);
    }
}
