<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\DataFixtures\dev\Member;

use App\Domain\Member\ValueObject\MemberStatus;
use App\Infrastructure\Adapter\Storage\Member\S3MemberUserbarStorage;
use App\Infrastructure\Persistence\Doctrine\Member\MemberEntity;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectManager;
use Ramsey\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Les membres des comptes de démonstration d'identity, sous **les mêmes identifiants** :
 * `venom` (administrateur), `marine` (modératrice), `anna`, puis `user_1` à `user_30`. On se connecte
 * chez identity avec l'un d'eux, et le `sub` du token désigne ici un membre qui existe déjà.
 *
 * Il faut les écrire ici parce que les fixtures d'identity ne passent pas par son outbox : le bus ne
 * les provisionnera jamais. Les identifiants sont recopiés de `UserFixtures` (service_identity), qui
 * explique leur schéma ; aucun code n'est partagé (`back_php/AGENTS.md`, règle 3), donc un identifiant
 * changé là-bas doit l'être ici aussi.
 *
 * `make fixtures` ne purge pas la table `member` : seules ces lignes sont écrites, créées si elles
 * manquent et remises à leur état de démonstration sinon. Les membres actifs venus du bus ne sont
 * jamais touchés.
 *
 * Le chargement retire d'abord ce qui ne désigne plus aucun compte d'identity : les pierres tombales
 * (comptes supprimés là-bas) et les anciens membres de démonstration, ceux dont l'identifiant a le
 * schéma des fixtures mais ne figure plus dans cette liste. Sans ce ménage, la table les accumule
 * d'un rechargement à l'autre. Sur le poste de dev, retirer une pierre tombale est sans risque : le
 * compte supprimé ne publie plus rien, et l'inbox (`processed_event`, pas purgée non plus) écarte
 * toujours sa création si elle est rejouée.
 *
 * La userbar de `venom` garde le nom que lui donnait l'API en_develop_v2 : un rechargement réécrit le
 * même objet au lieu d'en accumuler.
 */
final class MemberFixtures extends Fixture implements FixtureGroupInterface
{
    private const string USERBAR_DIR = '/assets/images/member/userbar/';

    /** @var array<string, array{username: string, profile: array<string, string>, userbarName: string|null}> */
    private const array NAMED_MEMBERS = [
        '00000000-0000-4000-8000-000000000001' => [
            'username' => 'venom',
            'profile' => [
                'city' => 'Paris',
                'hobbies' => 'Photographie, randonnée et jeux de société',
                'job' => 'Développeur',
                'quote' => 'Le code est fait pour être lu.',
                'signature' => 'venom — membre depuis le début',
                'website' => 'https://www.example.com',
            ],
            'userbarName' => 'wofkaaigfgl397kb9m1fdejruqjmggdk.png',
        ],
        '00000000-0000-4000-8000-000000000002' => [
            'username' => 'marine',
            'profile' => [
                'city' => 'Lyon',
                'signature' => 'Marine, modératrice',
            ],
            'userbarName' => null,
        ],
        '00000000-0000-4000-8000-000000000003' => [
            'username' => 'anna',
            'profile' => [],
            'userbarName' => null,
        ],
    ];

    /** Les comptes d'identity qui peuvent écrire une actualité : `venom` et `marine`. */
    private const array STAFF_IDS = [
        '00000000-0000-4000-8000-000000000001',
        '00000000-0000-4000-8000-000000000002',
    ];

    /** `user_1` à `user_30` : `UserFixtures::NB_USER` chez identity. */
    private const int GENERATED_MEMBER_COUNT = 30;

    private const string ID_PATTERN = '00000000-0000-4000-8000-%012d';

    private const int GENERATED_MEMBER_ID_OFFSET = 1000;

    /** Le préfixe commun à `ID_PATTERN` et aux identifiants des fixtures passées. */
    private const string FIXTURE_ID_PREFIX = '00000000-0000-4000-8000-';

    public function __construct(
        #[Autowire(param: 'kernel.project_dir')]
        private readonly string $projectDir,
        private readonly S3MemberUserbarStorage $userbarStorage,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $this->removeOrphans();

        $now = new DateTimeImmutable();
        // `username_as_of` est relue comme une heure UTC (`MemberMapper`), les autres dates non.
        $usernameAsOf = $now->setTimezone(new DateTimeZone('UTC'));

        foreach (self::members() as $id => $data) {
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
     * Les trois premiers sont toujours `venom`, `marine` et `anna`, dans cet ordre.
     *
     * @return list<string>
     */
    public static function userAccountIds(): array
    {
        return array_keys(self::members());
    }

    /**
     * Les membres dont le compte est administrateur ou modérateur chez identity : les seuls à
     * pouvoir écrire une actualité.
     *
     * @return list<string>
     */
    public static function staffUserAccountIds(): array
    {
        return self::STAFF_IDS;
    }

    public static function getGroups(): array
    {
        return ['dev'];
    }

    /**
     * Pierres tombales et anciens membres de démonstration : voir la description de la classe.
     */
    private function removeOrphans(): void
    {
        $this->entityManager->getConnection()->executeStatement(
            'DELETE FROM member WHERE status = :deleted'
            . ' OR (user_account_id::text LIKE :fixturePrefix AND user_account_id::text NOT IN (:fixtureIds))',
            [
                'deleted' => MemberStatus::Deleted->value,
                'fixturePrefix' => self::FIXTURE_ID_PREFIX . '%',
                'fixtureIds' => self::userAccountIds(),
            ],
            ['fixtureIds' => ArrayParameterType::STRING],
        );
    }

    /**
     * @return array<string, array{username: string, profile: array<string, string>, userbarName: string|null}>
     */
    private static function members(): array
    {
        $members = self::NAMED_MEMBERS;
        for ($index = 1; $index <= self::GENERATED_MEMBER_COUNT; ++$index) {
            $members[sprintf(self::ID_PATTERN, self::GENERATED_MEMBER_ID_OFFSET + $index)] = [
                'username' => 'user_' . $index,
                'profile' => [],
                'userbarName' => null,
            ];
        }

        return $members;
    }
}
