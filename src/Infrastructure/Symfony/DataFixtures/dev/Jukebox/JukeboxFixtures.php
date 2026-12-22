<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\DataFixtures\dev\Jukebox;

use App\Domain\Jukebox\ValueObject\CategoryTitle;
use App\Domain\Jukebox\ValueObject\SongTitle;
use App\Infrastructure\Adapter\Slug\SymfonySlugGenerator;
use App\Infrastructure\Adapter\Storage\Jukebox\S3SongAudioStorage;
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
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

/**
 * Jukebox de développement : l'arborescence de `assets/songs/`, telle quelle. Un dossier est une
 * catégorie, un sous-dossier une sous-catégorie, un MP3 un morceau de son dossier. Trier le jukebox,
 * c'est donc déplacer ou supprimer des fichiers puis relancer `make fixtures`, sans toucher au code.
 * Ces fichiers sont propres à un poste, jamais versionnés (`.gitignore`) : sans eux, sur un clone
 * neuf, le jukebox n'a que sa catégorie vide.
 *
 * - Un dossier sans aucun MP3, ni chez lui ni plus bas, ne donne pas de catégorie.
 * - L'intitulé d'une catégorie est unique, le nom d'un dossier ne l'est pas : un nom porté par
 *   plusieurs dossiers (`Dance/new`, `Zouk/new`) est remplacé par son chemin (« Dance - new »).
 * - `Jeux vidéo` n'a pas de dossier : c'est la catégorie vide, que git ne saurait pas versionner.
 *
 * Le titre est le nom du fichier sans `.mp3`, comme le ferait un envoi sans tags ; la durée est lue
 * par getID3, comme à l'envoi. Un MP3 illisible ou plus lourd que la borne de l'API arrête le
 * chargement en nommant le fichier.
 *
 * Chaque morceau est déposé sous un nom dérivé de son chemin : un rechargement réécrit les mêmes
 * objets au lieu d'en accumuler. Un morceau sur cinq n'a plus d'auteur, comme après la suppression
 * de son compte.
 *
 * Le compteur `song_count` n'est jamais écrit par l'entité (c'est le repository des morceaux qui le
 * tient) : la fixture, qui persiste les entités sans passer par lui, le recalcule à la fin.
 */
final class JukeboxFixtures extends Fixture implements DependentFixtureInterface, FixtureGroupInterface
{
    private const string ASSET_DIR = '/assets/songs';

    private const string EMPTY_CATEGORY = 'Jeux vidéo';

    public function __construct(
        #[Autowire(param: 'kernel.project_dir')]
        private readonly string $projectDir,
        private readonly S3SongAudioStorage $audioStorage,
        private readonly SymfonySlugGenerator $slugGenerator,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(param: 'app.song_audio.max_size')]
        private readonly int $maxSize,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create('fr_FR');
        $owners = MemberFixtures::userAccountIds();
        $files = $this->files();
        $categories = $this->categories($manager, $faker, $files);
        $this->category($manager, $faker, self::EMPTY_CATEGORY, null);

        foreach ($files as $rank => $file) {
            $ownerId = 1 === $rank % 5 ? null : $owners[$rank % count($owners)];
            $this->song($manager, $faker, $categories[$file->getRelativePath()], $file, $ownerId);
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

    /**
     * @return list<SplFileInfo>
     */
    private function files(): array
    {
        $directory = $this->projectDir . self::ASSET_DIR;

        if (!is_dir($directory)) {
            return [];
        }

        $finder = new Finder()
            ->files()
            ->in($directory)
            ->depth('>= 1')
            ->name('/\.mp3$/i')
            ->sortByName();

        return array_values(iterator_to_array($finder));
    }

    /**
     * Une catégorie par dossier qui contient un morceau, chez lui ou plus bas.
     *
     * @param list<SplFileInfo> $files
     *
     * @return array<string, CategoryEntity> indexées par le chemin du dossier
     */
    private function categories(ObjectManager $manager, Generator $faker, array $files): array
    {
        $paths = [];
        foreach ($files as $file) {
            for ($path = $file->getRelativePath(); !in_array($path, ['', '.'], true); $path = dirname($path)) {
                $paths[$path] = $this->slugGenerator->generate(basename($path))->toString();
            }
        }

        // Un parent est un préfixe du chemin de ses enfants : trié, il est toujours créé avant eux.
        ksort($paths, SORT_STRING);
        $uses = array_count_values($paths);
        $categories = [];

        foreach ($paths as $path => $slug) {
            // PHP change en entier une clé comme « 2024 ».
            $path = (string) $path;
            $title = 1 === $uses[$slug] ? basename($path) : str_replace('/', ' - ', $path);
            $categories[$path] = $this->category($manager, $faker, $title, $categories[dirname($path)] ?? null);
        }

        return $categories;
    }

    private function category(ObjectManager $manager, Generator $faker, string $title, ?CategoryEntity $parent): CategoryEntity
    {
        $createdAt = DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-3 years', '-1 year'));
        $title = CategoryTitle::fromString($title)->toString();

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

    private function song(ObjectManager $manager, Generator $faker, CategoryEntity $category, SplFileInfo $file, ?string $ownerId): void
    {
        $path = $file->getPathname();
        $weight = $file->getSize();

        if ($weight > $this->maxSize) {
            throw new RuntimeException(sprintf('"%s" is larger than the %d bytes the jukebox accepts.', $path, $this->maxSize));
        }

        $getId3 = new getID3();
        // Une pochette embarquée peut peser plusieurs Mio : inutile de la garder en mémoire.
        $getId3->option_save_attachments = false;

        $playtime = $getId3->analyze($path)['playtime_seconds'] ?? null;

        if (!is_numeric($playtime)) {
            throw new RuntimeException(sprintf('The jukebox fixtures cannot read the duration of "%s".', $path));
        }

        $fileName = md5($file->getRelativePathname()) . '.mp3';
        $createdAt = DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-1 year', '-1 day'));

        $song = new SongEntity();
        $song->setId(Uuid::uuid4());
        $song->setCategory($category);
        $song->setOwnerId(null === $ownerId ? null : Uuid::fromString($ownerId));
        $song->setTitle(SongTitle::fromFileName($file->getFilename())->toString());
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
