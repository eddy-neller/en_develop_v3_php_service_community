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
use Faker\Factory;
use Faker\Generator;
use Ramsey\Uuid\Uuid;

/**
 * Un carnet de contacts fourni, sur le modèle des fixtures de l'API en_develop_v2.
 *
 * D'abord trois liens écrits à la main entre les comptes nommés d'identity, un état de chaque :
 * venom et marine sont en contact ; anna a demandé venom, qui n'a pas encore répondu ; marine a
 * demandé anna, qui a ignoré la demande.
 *
 * Puis, pour chacun des trois, tiré au sort parmi `user_1` à `user_30` à chaque chargement : 5 à 10
 * contacts acceptés, 5 à 10 demandes envoyées et autant de reçues, en attente, et 1 à 3 demandes
 * reçues qu'il a ignorées. Enfin, un réseau entre les membres générés eux-mêmes, 2 à 6 liens
 * chacun, pour que leurs carnets ne soient pas vides non plus.
 *
 * Les règles du domaine tiennent comme en production : une seule ligne par paire de membres, quel
 * que soit le sens, et au plus `Contact::MAX_CONTACTS` contacts et `Contact::MAX_SENT_REQUESTS`
 * demandes envoyées par membre ; un lien qui les enfreindrait n'est pas écrit.
 */
final class ContactFixtures extends Fixture implements DependentFixtureInterface, FixtureGroupInterface
{
    private const int MIN_PER_STATE = 5;

    private const int MAX_PER_STATE = 10;

    private const int MIN_IGNORED = 1;

    private const int MAX_IGNORED = 3;

    private const int MIN_GENERATED_LINKS = 2;

    private const int MAX_GENERATED_LINKS = 6;

    /** @var array<string, true> les paires déjà liées, clé ordonnée : une seule ligne par paire */
    private array $pairs = [];

    /** @var array<string, int> contacts acceptés, par membre */
    private array $contactCounts = [];

    /** @var array<string, int> demandes envoyées et pas acceptées, par membre */
    private array $sentCounts = [];

    public function __construct(
        private readonly DoctrineContactRepository $contacts,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $this->pairs = [];
        $this->contactCounts = [];
        $this->sentCounts = [];

        $faker = Factory::create();
        $members = MemberFixtures::userAccountIds();
        [$venom, $marine, $anna] = $members;
        $generated = array_slice($members, 3);

        $this->link($faker, $venom, $marine, ContactStatus::Accepted);
        $this->link($faker, $anna, $venom, ContactStatus::Asked);
        $this->link($faker, $marine, $anna, ContactStatus::Ignored);

        foreach ([$venom, $marine, $anna] as $named) {
            $others = $this->unlinked($named, $generated);
            shuffle($others);

            foreach ($this->take($others, $faker->numberBetween(self::MIN_PER_STATE, self::MAX_PER_STATE)) as $other) {
                $faker->boolean() ? $this->link($faker, $named, $other, ContactStatus::Accepted) : $this->link($faker, $other, $named, ContactStatus::Accepted);
            }
            foreach ($this->take($others, $faker->numberBetween(self::MIN_PER_STATE, self::MAX_PER_STATE)) as $other) {
                $this->link($faker, $named, $other, ContactStatus::Asked);
            }
            foreach ($this->take($others, $faker->numberBetween(self::MIN_PER_STATE, self::MAX_PER_STATE)) as $other) {
                $this->link($faker, $other, $named, ContactStatus::Asked);
            }
            foreach ($this->take($others, $faker->numberBetween(self::MIN_IGNORED, self::MAX_IGNORED)) as $other) {
                $this->link($faker, $other, $named, ContactStatus::Ignored);
            }
        }

        foreach ($generated as $member) {
            $others = $this->unlinked($member, $generated);
            shuffle($others);

            foreach ($this->take($others, $faker->numberBetween(self::MIN_GENERATED_LINKS, self::MAX_GENERATED_LINKS)) as $other) {
                /** @var ContactStatus $status */
                $status = $faker->randomElement([
                    ContactStatus::Accepted, ContactStatus::Accepted, ContactStatus::Accepted,
                    ContactStatus::Asked, ContactStatus::Asked,
                    ContactStatus::Ignored,
                ]);
                $this->link($faker, $member, $other, $status);
            }
        }
    }

    public function getDependencies(): array
    {
        return [MemberFixtures::class];
    }

    public static function getGroups(): array
    {
        return ['dev'];
    }

    /**
     * @param list<string> $candidates
     *
     * @return list<string> les candidats qui n'ont encore aucun lien avec ce membre, ni lui-même
     */
    private function unlinked(string $member, array $candidates): array
    {
        return array_values(array_filter(
            $candidates,
            fn (string $candidate): bool => $candidate !== $member && !isset($this->pairs[$this->pairKey($member, $candidate)]),
        ));
    }

    /**
     * Retire les premiers éléments de la liste et les rend : un membre tiré pour un état ne l'est
     * pas pour le suivant.
     *
     * @param list<string> $pool
     *
     * @return list<string>
     */
    private function take(array &$pool, int $count): array
    {
        return array_splice($pool, 0, $count);
    }

    private function link(Generator $faker, string $requester, string $recipient, ContactStatus $status): void
    {
        $pair = $this->pairKey($requester, $recipient);
        if ($requester === $recipient || isset($this->pairs[$pair])) {
            return;
        }

        $requesterContacts = $this->contactCounts[$requester] ?? 0;
        $recipientContacts = $this->contactCounts[$recipient] ?? 0;
        $requesterSent = $this->sentCounts[$requester] ?? 0;

        if (ContactStatus::Accepted === $status) {
            if (max($requesterContacts, $recipientContacts) >= Contact::MAX_CONTACTS) {
                return;
            }
            $this->contactCounts[$requester] = $requesterContacts + 1;
            $this->contactCounts[$recipient] = $recipientContacts + 1;
        } else {
            if ($requesterSent >= Contact::MAX_SENT_REQUESTS) {
                return;
            }
            $this->sentCounts[$requester] = $requesterSent + 1;
        }

        $this->pairs[$pair] = true;

        $createdAt = DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-2 years', '-1 day'));
        // Une demande en attente n'a pas bougé depuis son envoi ; une réponse est venue plus tard.
        $updatedAt = ContactStatus::Asked === $status
            ? $createdAt
            : DateTimeImmutable::createFromMutable($faker->dateTimeBetween($createdAt->format(DATE_ATOM), 'now'));

        $this->contacts->add(Contact::reconstitute(
            id: ContactId::fromString(Uuid::uuid4()->toString()),
            requesterId: MemberId::fromString($requester),
            recipientId: MemberId::fromString($recipient),
            status: $status,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        ));
    }

    private function pairKey(string $first, string $second): string
    {
        return strcmp($first, $second) < 0 ? $first . '|' . $second : $second . '|' . $first;
    }
}
