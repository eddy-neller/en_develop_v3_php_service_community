<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\DataFixtures\dev\Guestbook;

use App\Domain\Guestbook\ValueObject\SignatureAuthor;
use App\Domain\Guestbook\ValueObject\SignatureMessage;
use App\Infrastructure\Persistence\Doctrine\Guestbook\SignatureEntity;
use DateTimeImmutable;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Ramsey\Uuid\Uuid;

/**
 * Livre d'or de développement, repris des fixtures de l'API en_develop_v2 : 70 signatures étalées
 * sur vingt ans, certaines corrigées depuis.
 */
final class SignatureFixtures extends Fixture implements FixtureGroupInterface
{
    public const int NB_SIGNATURE = 70;

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create('fr_FR');

        for ($i = 1; $i <= self::NB_SIGNATURE; ++$i) {
            // Faker n'accepte qu'un `DateTime` mutable comme borne.
            $createdAt = $faker->dateTimeBetween('-20 years', '-2 days');
            $updatedAt = $faker->dateTimeBetween($createdAt, '-1 day');

            $signature = new SignatureEntity();
            $signature->setId(Uuid::uuid4());
            // Bornes du Domain : la fixture écrit l'entité sans passer par les Value Objects.
            $signature->setAuthor(mb_substr($faker->userName(), 0, SignatureAuthor::MAX_LENGTH));
            $signature->setMessage($faker->realText($faker->numberBetween(60, SignatureMessage::MAX_LENGTH)));
            $signature->setCreatedAt(DateTimeImmutable::createFromMutable($createdAt));
            $signature->setUpdatedAt(DateTimeImmutable::createFromMutable($updatedAt));

            $manager->persist($signature);
        }

        $manager->flush();
    }

    public static function getGroups(): array
    {
        return ['dev'];
    }
}
