<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\DataFixtures\dev\Partner;

use App\Infrastructure\Adapter\Slug\SymfonySlugGenerator;
use App\Infrastructure\Persistence\Doctrine\Partner\PartnerEntity;
use App\Infrastructure\Symfony\DataFixtures\dev\Member\MemberFixtures;
use DateTimeImmutable;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Ramsey\Uuid\Uuid;

/**
 * Quinze partenaires, comme dans l'API en_develop_v2 : un sur deux est publié, les autres attendent
 * la décision d'un administrateur. Les membres de démonstration en sont propriétaires à tour de
 * rôle, sauf du dernier, dont le compte a été supprimé.
 *
 * Aucun n'a d'image : l'ancienne API n'en livrait pas non plus. Les URL visent `example.com`, pour
 * qu'un clic ne mène jamais à un vrai site tiré au hasard.
 */
final class PartnerFixtures extends Fixture implements DependentFixtureInterface, FixtureGroupInterface
{
    private const int COUNT = 15;

    public function __construct(
        private readonly SymfonySlugGenerator $slugGenerator,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create();
        $fakerFr = Factory::create('fr_FR');
        $owners = MemberFixtures::userAccountIds();

        for ($index = 1; $index <= self::COUNT; ++$index) {
            $title = $faker->unique()->company();
            $slug = $this->slugGenerator->generate($title)->toString();
            $createdAt = DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-3 years', '-1 month'));

            $partner = new PartnerEntity();
            $partner->setId(Uuid::uuid4());
            $partner->setOwnerId(self::COUNT === $index ? null : Uuid::fromString($owners[$index % count($owners)]));
            $partner->setTitle($title);
            $partner->setSlug($slug);
            $partner->setUrl(sprintf('https://%s.example.com', $slug));
            $partner->setDescription(['en' => $faker->realText(800), 'fr' => $fakerFr->realText(800)]);
            $partner->setClickCount($faker->numberBetween(0, 9999));
            $partner->setPublished(1 === $index % 2);
            $partner->setCreatedAt($createdAt);
            $partner->setUpdatedAt($createdAt);

            $manager->persist($partner);
        }

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [MemberFixtures::class];
    }

    public static function getGroups(): array
    {
        return ['dev'];
    }
}
