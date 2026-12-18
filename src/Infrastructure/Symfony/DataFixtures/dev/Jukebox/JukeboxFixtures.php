<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\DataFixtures\dev\Jukebox;

use App\Infrastructure\Adapter\Jukebox\Storage\S3SongAudioStorage;
use App\Infrastructure\Adapter\Slug\SymfonySlugGenerator;
use App\Infrastructure\Persistence\Doctrine\Jukebox\CategoryEntity;
use App\Infrastructure\Persistence\Doctrine\Jukebox\SongEntity;
use App\Infrastructure\Symfony\DataFixtures\dev\Member\MemberFixtures;
use DateTimeImmutable;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Faker\Generator;
use getID3;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Jukebox de développement : les deux MP3 de l'API en_develop_v2, versionnés dans `assets/songs/`,
 * rangés sur deux branches pour que les totaux de branche aient un sens.
 *
 * ```text
 * Anime    └── City Hunter (Without You)
 * J-Pop    └── TM Network  (Get Wild)
 * Jeux vidéo                (vide)
 * ```
 *
 * L'ancienne API ajoutait trente morceaux sans fichier, qu'aucun lecteur ne pouvait jouer : ils ne
 * sont pas repris. Le titre est le nom du fichier sans `.mp3`, comme le ferait un envoi sans tags ;
 * la durée est lue par getID3, comme à l'envoi.
 *
 * Chaque morceau est déposé sous un nom dérivé de son fichier : un rechargement réécrit les mêmes
 * objets au lieu d'en accumuler. Le second n'a plus d'auteur, comme après la suppression de son
 * compte.
 *
 * Le compteur `song_count` n'est jamais écrit par l'entité (c'est le repository des morceaux qui le
 * tient) : la fixture, qui persiste les entités sans passer par lui, le recalcule à la fin.
 */
final class JukeboxFixtures extends Fixture implements DependentFixtureInterface, FixtureGroupInterface
{
    private const string ASSET_DIR = '/assets/songs/';

    /**
     * Intitulé => sous-catégories, chacune avec ses fichiers.
     *
     * @var array<string, array<string, list<string>>>
     */
    private const array TREE = [
        'Anime' => ['City Hunter' => ['City Hunter - Without You.mp3']],
        'J-Pop' => ['TM Network' => ['TM Network - Get Wild (Second Version).mp3']],
        'Jeux vidéo' => [],
    ];

    public function __construct(
        #[Autowire(param: 'kernel.project_dir')]
        private readonly string $projectDir,
        private readonly S3SongAudioStorage $audioStorage,
        private readonly SymfonySlugGenerator $slugGenerator,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create('fr_FR');
        $owners = MemberFixtures::userAccountIds();
        $rank = 0;

        foreach (self::TREE as $title => $children) {
            $parent = $this->category($manager, $faker, $title, null);

            foreach ($children as $childTitle => $files) {
                $category = $this->category($manager, $faker, $childTitle, $parent);

                foreach ($files as $file) {
                    // Le dernier morceau n'a plus d'auteur.
                    $ownerId = 0 === $rank ? $owners[0] : null;
                    $this->song($manager, $faker, $category, $file, $ownerId);
                    ++$rank;
                }
            }
        }

        $manager->flush();

        $this->entityManager->getConnection()->executeStatement(
            'UPDATE jukebox_category c SET song_count = (SELECT COUNT(*) FROM jukebox_song s WHERE s.category_id = c.id)',
        );
    }

    public function getDependencies(): array
    {
        return [MemberFixtures::class];
    }

    public static function getGroups(): array
    {
        return ['dev'];
    }

    private function category(ObjectManager $manager, Generator $faker, string $title, ?CategoryEntity $parent): CategoryEntity
    {
        $createdAt = DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-3 years', '-1 year'));

        $category = new CategoryEntity();
        $category->setId(Uuid::uuid4());
        $category->setParent($parent);
        $category->setTitle($title);
        $category->setSlug($this->slugGenerator->generate($title)->toString());
        $category->setDescription($parent instanceof CategoryEntity ? null : $faker->realText(200));
        $category->setCreatedAt($createdAt);
        $category->setUpdatedAt($createdAt);

        $manager->persist($category);

        return $category;
    }

    private function song(ObjectManager $manager, Generator $faker, CategoryEntity $category, string $file, ?string $ownerId): void
    {
        $path = $this->projectDir . self::ASSET_DIR . $file;
        $weight = is_file($path) ? filesize($path) : false;
        $playtime = false === $weight ? null : (new getID3()->analyze($path)['playtime_seconds'] ?? null);

        if (false === $weight || !is_numeric($playtime)) {
            throw new RuntimeException(sprintf('The jukebox fixtures need a readable "assets/songs/%s".', $file));
        }

        $fileName = md5($file) . '.mp3';
        $createdAt = DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-1 year', '-1 day'));

        $song = new SongEntity();
        $song->setId(Uuid::uuid4());
        $song->setCategory($category);
        $song->setOwnerId(null === $ownerId ? null : Uuid::fromString($ownerId));
        $song->setTitle(pathinfo($file, PATHINFO_FILENAME));
        $song->setFileName($fileName);
        $song->setMsDuration((int) round((float) $playtime * 1000));
        $song->setWeight($weight);
        $song->setListenCount($faker->numberBetween(0, 9999));
        $song->setCreatedAt($createdAt);
        $song->setUpdatedAt($createdAt);

        $manager->persist($song);
        $this->audioStorage->upload($fileName, $path);
    }
}
