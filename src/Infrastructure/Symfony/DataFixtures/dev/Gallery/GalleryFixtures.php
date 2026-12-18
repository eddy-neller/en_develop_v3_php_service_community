<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\DataFixtures\dev\Gallery;

use App\Infrastructure\Adapter\Gallery\Storage\S3GalleryImageStorage;
use App\Infrastructure\Adapter\Slug\SymfonySlugGenerator;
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
 * Galerie de développement : trente catégories sur quatre niveaux (2, 4, 8, 16), comme l'arbre de
 * l'API en_develop_v2, et soixante images, deux dans chaque catégorie.
 *
 * Les images reprennent à tour de rôle les huit visuels versionnés dans `assets/images/gallery/`,
 * chacune sous son propre nom, dérivé de son rang : un rechargement réécrit les mêmes objets au lieu
 * d'en accumuler, et supprimer une image n'en prive aucune autre de son fichier. Les dernières n'ont
 * plus d'auteur, comme après la suppression de son compte.
 *
 * Le compteur `image_count` n'est jamais écrit par l'entité (c'est le repository d'images qui le
 * tient) : la fixture, qui persiste les entités sans passer par lui, le recalcule à la fin.
 */
final class GalleryFixtures extends Fixture implements DependentFixtureInterface, FixtureGroupInterface
{
    private const string ASSET_DIR = '/assets/images/gallery/';

    private const int IMAGES_PER_CATEGORY = 2;

    private const int IMAGES_WITHOUT_OWNER = 4;

    /** @var array<string, array<string, array<string, list<string>>>> */
    private const array TREE = [
        'Nature' => [
            'Landscapes' => ['Mountains' => ['Alps', 'Pyrenees'], 'Seas' => ['Atlantic', 'Mediterranean']],
            'Animals' => ['Birds' => ['Raptors', 'Seabirds'], 'Mammals' => ['Big cats', 'Marine mammals']],
        ],
        'Art' => [
            'Painting' => ['Oil' => ['Portraits', 'Still lifes'], 'Watercolour' => ['Botanical', 'Seascapes']],
            'Sculpture' => ['Stone' => ['Marble', 'Granite'], 'Metal' => ['Bronze', 'Steel']],
        ],
    ];

    /** @var list<CategoryEntity> */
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

        foreach (self::TREE as $root => $children) {
            $rootEntity = $this->category($manager, $faker, $root, null);

            foreach ($children as $child => $grandChildren) {
                $childEntity = $this->category($manager, $faker, $child, $rootEntity);

                foreach ($grandChildren as $grandChild => $leaves) {
                    $grandChildEntity = $this->category($manager, $faker, $grandChild, $childEntity);

                    foreach ($leaves as $leaf) {
                        $this->category($manager, $faker, $leaf, $grandChildEntity);
                    }
                }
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

    private function category(ObjectManager $manager, Generator $faker, string $title, ?CategoryEntity $parent): CategoryEntity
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
        $this->categories[] = $category;

        return $category;
    }

    private function images(ObjectManager $manager, Generator $faker): void
    {
        $visuals = glob($this->projectDir . self::ASSET_DIR . '*.jpg');

        if (false === $visuals || [] === $visuals) {
            throw new RuntimeException('The gallery fixtures need the visuals of assets/images/gallery/.');
        }

        $owners = MemberFixtures::userAccountIds();
        $total = count($this->categories) * self::IMAGES_PER_CATEGORY;
        $rank = 0;

        foreach ($this->categories as $category) {
            for ($index = 0; $index < self::IMAGES_PER_CATEGORY; ++$index) {
                $visual = $visuals[$rank % count($visuals)];
                $size = getimagesize($visual);
                $weight = filesize($visual);

                if (false === $size || false === $weight) {
                    throw new RuntimeException(sprintf('Unreadable gallery visual "%s".', basename($visual)));
                }

                $imageName = md5('gallery-fixture-' . $rank) . '.jpg';
                $createdAt = DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-1 year', '-1 day'));

                $image = new ImageEntity();
                $image->setId(Uuid::uuid4());
                $image->setCategory($category);
                $image->setOwnerId($rank >= $total - self::IMAGES_WITHOUT_OWNER ? null : Uuid::fromString($owners[$rank % count($owners)]));
                $image->setImageName($imageName);
                $image->setWidth($size[0]);
                $image->setHeight($size[1]);
                $image->setWeight($weight);
                $image->setViewCount($faker->numberBetween(0, 5000));
                $image->setCreatedAt($createdAt);
                $image->setUpdatedAt($createdAt);

                $manager->persist($image);
                $this->imageStorage->upload($imageName, $visual);
                ++$rank;
            }
        }
    }
}
