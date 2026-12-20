<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\DataFixtures\dev\Contact;

use App\Domain\Contact\Model\Contact;
use App\Domain\Contact\ValueObject\ContactId;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Domain\Contact\ValueObject\MemberId;
use App\Infrastructure\Persistence\Doctrine\Contact\DoctrineContactRepository;
use App\Infrastructure\Symfony\DataFixtures\dev\Member\MemberFixtures;
use DateTimeImmutable;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Ramsey\Uuid\Uuid;

/**
 * Un carnet de contacts entre les trois membres de démonstration, un état de chaque :
 *
 * - alice et bob sont en contact ;
 * - charlie a demandé alice, qui n'a pas encore répondu ;
 * - bob a demandé charlie, qui a ignoré la demande.
 *
 * Connecté en alice, on voit donc un contact et une demande reçue ; en charlie, une demande envoyée
 * en attente et une demande reçue ignorée.
 */
final class ContactFixtures extends Fixture implements DependentFixtureInterface, FixtureGroupInterface
{
    public function __construct(
        private readonly DoctrineContactRepository $contacts,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        [$alice, $bob, $charlie] = MemberFixtures::userAccountIds();

        $this->contact($alice, $bob, ContactStatus::Accepted, '-20 days');
        $this->contact($charlie, $alice, ContactStatus::Asked, '-3 days');
        $this->contact($bob, $charlie, ContactStatus::Ignored, '-10 days');
    }

    public function getDependencies(): array
    {
        return [MemberFixtures::class];
    }

    public static function getGroups(): array
    {
        return ['dev'];
    }

    private function contact(string $requester, string $recipient, ContactStatus $status, string $when): void
    {
        $createdAt = new DateTimeImmutable($when);

        $this->contacts->add(Contact::reconstitute(
            id: ContactId::fromString(Uuid::uuid4()->toString()),
            requesterId: MemberId::fromString($requester),
            recipientId: MemberId::fromString($recipient),
            status: $status,
            createdAt: $createdAt,
            updatedAt: $createdAt,
        ));
    }
}
