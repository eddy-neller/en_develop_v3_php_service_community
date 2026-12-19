<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\DataFixtures\dev\Gallery;

use App\Infrastructure\Adapter\Slug\SymfonySlugGenerator;
use App\Infrastructure\Adapter\Storage\Gallery\S3GalleryImageStorage;
use App\Infrastructure\Persistence\Doctrine\Gallery\CategoryEntity;
use App\Infrastructure\Persistence\Doctrine\Gallery\ImageEntity;
use App\Infrastructure\Symfony\DataFixtures\dev\Member\MemberFixtures;
use DateTimeImmutable;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Faker\Generator;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Galerie de développement, rangée comme le dossier de photos dont viennent ses visuels :
 *
 * ```text
 * Animaux · Capoeira · Paysage
 * Films  └── Matrix
 * Manga  └── Akira, Evangelion, Trigun… (dix-sept séries)
 * ```
 *
 * Chaque visuel de `assets/images/gallery/` porte le chemin de sa catégorie (`manga-akira-02.jpg`
 * est la deuxième image d'Akira, sous Manga) : la fixture range une image par fichier, et un
 * fichier ajouté au dossier apparaît au prochain `make fixtures`. Films n'a d'images que dans sa
 * sous-catégorie : son compteur direct est à zéro, son total de branche non.
 *
 * Chaque image est déposée sous un nom dérivé de son fichier : un rechargement réécrit les mêmes
 * objets au lieu d'en accumuler. Les dernières n'ont plus d'auteur, comme après la suppression de
 * son compte.
 *
 * Le compteur `image_count` n'est jamais écrit par l'entité (c'est le repository d'images qui le
 * tient) : la fixture, qui persiste les entités sans passer par lui, le recalcule à la fin.
 */
final class GalleryFixtures extends Fixture implements DependentFixtureInterface, FixtureGroupInterface
{
    private const string ASSET_DIR = '/assets/images/gallery/';

    private const int IMAGES_WITHOUT_OWNER = 4;

    /**
     * Intitulé => [préfixe des fichiers, sous-catégories].
     *
     * @var array<string, array{0: string, 1: array<string, string>}>
     */
    private const array TREE = [
        'Animaux' => ['animaux', []],
        'Capoeira' => ['capoeira', []],
        'Films' => ['films', ['Matrix' => 'films-matrix']],
        'Manga' => ['manga', [
            'Ah! My Goddess' => 'manga-ah-my-goddess',
            'Akira' => 'manga-akira',
            'Albator' => 'manga-albator',
            'Angel Sanctuary' => 'manga-angel-sanctuary',
            'Blood' => 'manga-blood',
            'City Hunter' => 'manga-city-hunter',
            'Cowboy Bebop' => 'manga-cowboy-beebop',
            'Dragon Ball' => 'manga-dragon-ball',
            'Escaflowne' => 'manga-escaflowne',
            'Evangelion' => 'manga-evangelion',
            'Family Compo' => 'manga-family-compo',
            'Ghost in the Shell' => 'manga-ghost-in-the-shell',
            'Hellsing' => 'manga-hellsing',
            'Kenshin' => 'manga-kenshin',
            'Love Hina' => 'manga-love-hina',
            'Ranma' => 'manga-ranma',
            'Trigun' => 'manga-trigun',
        ]],
        'Paysage' => ['paysage', []],
    ];

    /** @var array<string, CategoryEntity> préfixe des fichiers => catégorie */
    private array $categories = [];

    public function __construct(
        #[Autowire(param: 'kernel.project_dir')]
        private readonly string $projectDir,
        private readonly S3GalleryImageStorage $imageStorage,
        private readonly SymfonySlugGenerator $slugGenerator,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create('fr_FR');
        $this->categories = [];

        foreach (self::TREE as $title => [$prefix, $children]) {
            $parent = $this->category($manager, $faker, $title, $prefix, null);

            foreach ($children as $childTitle => $childPrefix) {
                $this->category($manager, $faker, $childTitle, $childPrefix, $parent);
            }
        }

        $this->images($manager, $faker);
        $manager->flush();

        $this->entityManager->getConnection()->executeStatement(
            'UPDATE gallery_category c SET image_count = (SELECT COUNT(*) FROM gallery_image i WHERE i.category_id = c.id)',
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

    private function category(ObjectManager $manager, Generator $faker, string $title, string $prefix, ?CategoryEntity $parent): CategoryEntity
    {
        $createdAt = DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-3 years', '-1 year'));

        $category = new CategoryEntity();
        $category->setId(Uuid::uuid4());
        $category->setParent($parent);
        $category->setTitle($title);
        $category->setSlug($this->slugGenerator->generate($title)->toString());
        $category->setDescription(0 === count($this->categories) % 3 ? null : $faker->realText(200));
        $category->setCreatedAt($createdAt);
        $category->setUpdatedAt($createdAt);

        $manager->persist($category);
        $this->categories[$prefix] = $category;

        return $category;
    }

    private function images(ObjectManager $manager, Generator $faker): void
    {
        $owners = MemberFixtures::userAccountIds();
        $visuals = [];

        foreach (array_keys($this->categories) as $prefix) {
            foreach (glob($this->projectDir . self::ASSET_DIR . $prefix . '-[0-9][0-9].jpg') ?: [] as $visual) {
                $visuals[] = [$prefix, $visual];
            }
        }

        if ([] === $visuals) {
            throw new RuntimeException('The gallery fixtures need the visuals of assets/images/gallery/.');
        }

        foreach ($visuals as $rank => [$prefix, $visual]) {
            $size = getimagesize($visual);
            $weight = filesize($visual);

            if (false === $size || false === $weight) {
                throw new RuntimeException(sprintf('Unreadable gallery visual "%s".', basename($visual)));
            }

            $imageName = md5(basename($visual)) . '.jpg';
            $createdAt = DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-1 year', '-1 day'));
            $withoutOwner = $rank >= count($visuals) - self::IMAGES_WITHOUT_OWNER;

            $image = new ImageEntity();
            $image->setId(Uuid::uuid4());
            $image->setCategory($this->categories[$prefix]);
            $image->setOwnerId($withoutOwner ? null : Uuid::fromString($owners[$rank % count($owners)]));
            $image->setImageName($imageName);
            $image->setWidth($size[0]);
            $image->setHeight($size[1]);
            $image->setWeight($weight);
            $image->setViewCount($faker->numberBetween(0, 5000));
            $image->setCreatedAt($createdAt);
            $image->setUpdatedAt($createdAt);

            $manager->persist($image);
            $this->imageStorage->upload($imageName, $visual);
        }
    }
}
