<?php

declare(strict_types=1);

namespace App\Application\Contact\UseCase\Query\DisplayContactWithMember;

use App\Application\Contact\Port\ContactMemberDirectoryInterface;
use App\Application\Contact\Port\ContactRepositoryInterface;
use App\Application\Contact\ReadModel\ContactItem;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\Contact\Model\Contact;
use App\Domain\Contact\ValueObject\MemberId;

final readonly class DisplayContactWithMemberQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private ContactRepositoryInterface $repository,
        private ContactMemberDirectoryInterface $members,
    ) {
    }

    public function handle(DisplayContactWithMemberQuery $query): ?ContactItem
    {
        $viewerId = MemberId::fromString($query->viewerId);
        $contact = $this->repository->findBetween($viewerId, MemberId::fromString($query->memberId));

        if (!$contact instanceof Contact) {
            return null;
        }

        return ContactItem::fromContact($contact, $this->members->findByIds([$contact->getRequesterId(), $contact->getRecipientId()]), $viewerId);
    }
}
