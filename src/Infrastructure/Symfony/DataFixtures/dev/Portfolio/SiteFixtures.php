<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\DataFixtures\dev\Portfolio;

use App\Domain\Portfolio\ValueObject\SiteDate;
use App\Infrastructure\Adapter\Slug\SymfonySlugGenerator;
use App\Infrastructure\Adapter\Storage\Portfolio\S3SiteImageStorage;
use App\Infrastructure\Persistence\Doctrine\Portfolio\SiteEntity;
use DateTimeImmutable;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * Portfolio de développement, repris des fixtures de l'API en_develop_v2 : vingt sites publiés,
 * leurs traductions françaises, et leurs captures d'écran déposées dans le bucket.
 *
 * Les images gardent le nom que leur donnait l'ancienne API : un rechargement réécrit les mêmes
 * objets au lieu d'en accumuler. Certaines dépassent les bornes d'un téléversement (2 Mio,
 * 1280x960) : elles datent d'avant ces bornes, et une fixture ne passe pas par le validateur.
 */
final class SiteFixtures extends Fixture implements FixtureGroupInterface
{
    private const string DATA_FILE = __DIR__ . '/sites.yaml';

    public function __construct(
        #[Autowire(param: 'kernel.project_dir')]
        private readonly string $projectDir,
        private readonly S3SiteImageStorage $imageStorage,
        private readonly SymfonySlugGenerator $slugGenerator,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create();

        foreach ($this->sites() as $data) {
            $createdAt = DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-3 years', '-1 month'));

            $site = new SiteEntity();
            $site->setId(Uuid::uuid4());
            $site->setTitle($data['title']);
            $site->setSlug($this->slugGenerator->generate($data['title'])->toString());
            $site->setUrl($data['url']);
            $site->setDate(SiteDate::fromString($data['date'])->toDateTime());
            $site->setRole($data['role']);
            $site->setTechnology($data['technology']);
            $site->setDescription($data['description']);
            $site->setClickCount($faker->numberBetween(5000, 50000));
            $site->setPublished(true);
            $site->setImageName($data['imageName']);
            $site->setCreatedAt($createdAt);
            $site->setUpdatedAt($createdAt);

            $manager->persist($site);

            if (null !== $data['imageName']) {
                $this->imageStorage->upload(
                    $data['imageName'],
                    $this->projectDir . '/assets/images/portfolio/site/' . $data['imageName'],
                );
            }
        }

        $manager->flush();
    }

    public static function getGroups(): array
    {
        return ['dev'];
    }

    /**
     * @return list<array{title: string, url: string, date: string, role: array<string, string>, technology: string, description: array<string, string>, imageName: string|null}>
     */
    private function sites(): array
    {
        $data = Yaml::parseFile(self::DATA_FILE);

        if (!is_array($data) || !isset($data['sites']) || !is_array($data['sites'])) {
            throw new RuntimeException('The portfolio fixture file has no "sites" list.');
        }

        /** @var list<array{title: string, url: string, date: string, role: array<string, string>, technology: string, description: array<string, string>, imageName: string|null}> $sites */
        $sites = $data['sites'];

        return $sites;
    }
}
