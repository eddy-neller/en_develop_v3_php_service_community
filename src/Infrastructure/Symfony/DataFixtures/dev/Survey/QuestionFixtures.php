<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\DataFixtures\dev\Survey;

use App\Infrastructure\Adapter\Slug\SymfonySlugGenerator;
use App\Infrastructure\Persistence\Doctrine\Survey\AnswerEntity;
use App\Infrastructure\Persistence\Doctrine\Survey\QuestionEntity;
use DateTimeImmutable;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Ramsey\Uuid\Uuid;

/**
 * Quinze questions de deux à huit réponses, comme dans l'API en_develop_v2 : une sur deux est
 * publiée. Contrairement à l'ancienne, aucune n'a d'auteur.
 *
 * Une sur cinq n'a encore aucun vote : ce sont les seules dont un administrateur peut changer les
 * réponses, les autres répondent 409.
 */
final class QuestionFixtures extends Fixture implements FixtureGroupInterface
{
    private const int COUNT = 15;

    public function __construct(
        private readonly SymfonySlugGenerator $slugGenerator,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create();

        for ($index = 1; $index <= self::COUNT; ++$index) {
            $title = $faker->unique()->realText(30);
            $createdAt = DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-3 years', '-1 month'));
            $voted = 0 !== $index % 5;

            $question = new QuestionEntity();
            $question->setId(Uuid::uuid4());
            $question->setTitle($title);
            $question->setSlug($this->slugGenerator->generate($title)->toString());
            $question->setPublished(1 === $index % 2);
            $question->setCreatedAt($createdAt);
            $question->setUpdatedAt($createdAt);

            $answerCount = $faker->numberBetween(2, 8);
            for ($position = 0; $position < $answerCount; ++$position) {
                $answer = new AnswerEntity();
                $answer->setId(Uuid::uuid4());
                $answer->setTitle($faker->unique()->realText(30));
                $answer->setPosition($position);
                $answer->setVoteCount($voted ? $faker->numberBetween(0, 99) : 0);
                $answer->setQuestion($question);
                $question->addAnswer($answer);
            }

            $manager->persist($question);
        }

        $manager->flush();
    }

    public static function getGroups(): array
    {
        return ['dev'];
    }
}
