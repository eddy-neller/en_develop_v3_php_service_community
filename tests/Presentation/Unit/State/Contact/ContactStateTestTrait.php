<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Contact;

use App\Application\Contact\ReadModel\ContactItem;
use App\Application\Contact\ReadModel\ContactMember;
use App\Presentation\Contact\Security\CurrentMember;
use DateTimeImmutable;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\UserInterface;

trait ContactStateTestTrait
{
    private const string CONTACT_ID = '770e8400-e29b-41d4-a716-446655440001';

    private const string REQUESTER_ID = '550e8400-e29b-41d4-a716-446655440011';

    private const string RECIPIENT_ID = '550e8400-e29b-41d4-a716-446655440022';

    /**
     * L'auteur est connu ici sous le pseudo « alice » ; le destinataire ne l'est pas encore.
     */
    private function createContactItem(string $status = 'asked'): ContactItem
    {
        return new ContactItem(
            id: self::CONTACT_ID,
            status: $status,
            requesterId: self::REQUESTER_ID,
            requester: new ContactMember(self::REQUESTER_ID, 'alice'),
            recipientId: self::RECIPIENT_ID,
            recipient: null,
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-02 10:00:00'),
        );
    }

    /**
     * Sans argument, un visiteur anonyme.
     */
    private function currentMember(?string $userAccountId = self::REQUESTER_ID): CurrentMember
    {
        $user = null;

        if (null !== $userAccountId) {
            $user = $this->createStub(UserInterface::class);
            $user->method('getUserIdentifier')->willReturn($userAccountId);
        }

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);

        return new CurrentMember($security);
    }
}
