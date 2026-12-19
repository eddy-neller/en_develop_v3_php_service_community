<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\DataFixtures\dev\Member;

use App\Infrastructure\Adapter\Storage\Member\S3MemberUserbarStorage;
use App\Infrastructure\Persistence\Doctrine\Member\MemberEntity;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Ramsey\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Trois membres de démonstration, pour voir des fiches remplies sans passer par identity.
 *
 * Leurs identifiants sont fixes et **n'existent pas chez identity** : ses fixtures tirent des UUID au
 * hasard, et les vrais comptes arrivent ici par le bus. C'est pourquoi `make fixtures` ne purge pas
 * la table `member` : seules ces trois lignes sont écrites, créées si elles manquent et remises à
 * leur état de démonstration sinon. Les membres venus du bus ne sont jamais touchés.
 *
 * La userbar d'Alice garde le nom que lui donnait l'API en_develop_v2 : un rechargement réécrit le
 * même objet au lieu d'en accumuler.
 */
final class MemberFixtures extends Fixture implements FixtureGroupInterface
{
    private const string USERBAR_DIR = '/assets/images/member/userbar/';

    /** @var array<string, array{username: string, profile: array<string, string>, userbarName: string|null}> */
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
            'userbarName' => 'wofkaaigfgl397kb9m1fdejruqjmggdk.png',
        ],
        '00000000-0000-4000-8000-00000000c002' => [
            'username' => 'demo_bob',
            'profile' => [
                'city' => 'Lyon',
                'signature' => 'Bob, de passage',
            ],
            'userbarName' => null,
        ],
        '00000000-0000-4000-8000-00000000c003' => [
            'username' => 'demo_charlie',
            'profile' => [],
            'userbarName' => null,
        ],
    ];

    public function __construct(
        #[Autowire(param: 'kernel.project_dir')]
        private readonly string $projectDir,
        private readonly S3MemberUserbarStorage $userbarStorage,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $now = new DateTimeImmutable();
        // `username_as_of` est relue comme une heure UTC (`MemberMapper`), les autres dates non.
        $usernameAsOf = $now->setTimezone(new DateTimeZone('UTC'));

        foreach (self::MEMBERS as $id => $data) {
            $userAccountId = Uuid::fromString($id);

            $member = $manager->find(MemberEntity::class, $userAccountId);
            if (!$member instanceof MemberEntity) {
                $member = new MemberEntity();
                $member->setUserAccountId($userAccountId);
                $member->setCreatedAt($now);
                $manager->persist($member);
            }

            $member->setUsername($data['username']);
            $member->setUsernameAsOf($usernameAsOf);
            $member->setStatus('active');
            $member->setProfile($data['profile']);
            $member->setUserbarName($data['userbarName']);
            $member->setUpdatedAt($now);

            if (null !== $data['userbarName']) {
                $this->userbarStorage->upload($data['userbarName'], $this->projectDir . self::USERBAR_DIR . $data['userbarName']);
            }
        }

        $manager->flush();
    }

    /**
     * Les comptes des membres de démonstration, pour les fixtures qui leur attribuent un contenu.
     *
     * @return list<string>
     */
    public static function userAccountIds(): array
    {
        return array_keys(self::MEMBERS);
    }

    public static function getGroups(): array
    {
        return ['dev'];
    }
}
