<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\DataFixtures\dev\Member;

use App\Infrastructure\Persistence\Doctrine\Member\MemberEntity;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Ramsey\Uuid\Uuid;

/**
 * Trois membres de démonstration, pour voir des fiches remplies sans passer par identity.
 *
 * Leurs identifiants sont fixes et **n'existent pas chez identity** : ses fixtures tirent des UUID au
 * hasard, et les vrais comptes arrivent ici par le bus. C'est pourquoi `make fixtures` ne purge pas
 * la table `member` : ces trois lignes ne sont écrites que si elles manquent.
 */
final class MemberFixtures extends Fixture implements FixtureGroupInterface
{
    /** @var array<string, array{username: string, profile: array<string, string>}> */
    private const array MEMBERS = [
        '00000000-0000-4000-8000-00000000c001' => [
            'username' => 'demo_alice',
            'profile' => [
                'city' => 'Paris',
                'hobbies' => 'Photographie, randonnée et jeux de société',
                'job' => 'Développeuse',
                'quote' => 'Le code est fait pour être lu.',
                'signature' => 'Alice — membre depuis le début',
                'website' => 'https://www.example.com',
            ],
        ],
        '00000000-0000-4000-8000-00000000c002' => [
            'username' => 'demo_bob',
            'profile' => [
                'city' => 'Lyon',
                'signature' => 'Bob, de passage',
            ],
        ],
        '00000000-0000-4000-8000-00000000c003' => [
            'username' => 'demo_charlie',
            'profile' => [],
        ],
    ];

    public function load(ObjectManager $manager): void
    {
        $now = new DateTimeImmutable();
        // `username_as_of` est relue comme une heure UTC (`MemberMapper`), les autres dates non.
        $usernameAsOf = $now->setTimezone(new DateTimeZone('UTC'));

        foreach (self::MEMBERS as $id => $data) {
            $userAccountId = Uuid::fromString($id);

            if (null !== $manager->find(MemberEntity::class, $userAccountId)) {
                continue;
            }

            $member = new MemberEntity();
            $member->setUserAccountId($userAccountId);
            $member->setUsername($data['username']);
            $member->setUsernameAsOf($usernameAsOf);
            $member->setStatus('active');
            $member->setProfile($data['profile']);
            $member->setCreatedAt($now);
            $member->setUpdatedAt($now);

            $manager->persist($member);
        }

        $manager->flush();
    }

    public static function getGroups(): array
    {
        return ['dev'];
    }
}
