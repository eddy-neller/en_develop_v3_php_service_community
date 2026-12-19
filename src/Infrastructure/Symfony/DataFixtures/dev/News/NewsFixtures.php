<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\DataFixtures\dev\News;

use App\Infrastructure\Adapter\Slug\SymfonySlugGenerator;
use App\Infrastructure\Persistence\Doctrine\News\ArticleEntity;
use App\Infrastructure\Persistence\Doctrine\News\CommentEntity;
use App\Infrastructure\Symfony\DataFixtures\dev\Member\MemberFixtures;
use DateTimeImmutable;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Faker\Generator;
use Ramsey\Uuid\Uuid;

/**
 * Quinze articles et cent cinquante commentaires, comme dans l'API en_develop_v2 : un article sur
 * deux est publié, chacun a au moins un commentaire, et le reste se répartit au hasard.
 *
 * Les membres de démonstration écrivent à tour de rôle, articles et commentaires, sauf le dernier
 * article, dont le compte a été supprimé. Ce service ne connaît pas les rôles (ils sont dans le
 * jeton) : rien ne vérifie ici qu'un auteur d'article est modérateur.
 *
 * Les fixtures écrivent sans passer par le repository : le compteur de chaque article est donc
 * posé ici, égal au nombre de ses commentaires. Aucun n'a d'image : les images de démonstration
 * viendront de picsum, avec celles des partenaires.
 */
final class NewsFixtures extends Fixture implements DependentFixtureInterface, FixtureGroupInterface
{
    private const int ARTICLE_COUNT = 15;

    private const int COMMENT_COUNT = 150;

    public function __construct(
        private readonly SymfonySlugGenerator $slugGenerator,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create();
        $fakerFr = Factory::create('fr_FR');
        $authors = MemberFixtures::userAccountIds();

        /** @var list<ArticleEntity> $articles */
        $articles = [];

        for ($index = 1; $index <= self::ARTICLE_COUNT; ++$index) {
            $articles[] = $this->article($faker, $fakerFr, self::ARTICLE_COUNT === $index ? null : $authors[$index % count($authors)], 1 === $index % 2);
        }

        // Au moins un commentaire par article, puis le reste au hasard.
        $commentCounts = array_fill(0, self::ARTICLE_COUNT, 1);
        for ($index = self::ARTICLE_COUNT; $index < self::COMMENT_COUNT; ++$index) {
            ++$commentCounts[$faker->numberBetween(0, self::ARTICLE_COUNT - 1)];
        }

        foreach ($articles as $rank => $article) {
            $article->setCommentCount($commentCounts[$rank]);
            $manager->persist($article);

            for ($index = 0; $index < $commentCounts[$rank]; ++$index) {
                $manager->persist($this->comment($faker, $article, $authors[($rank + $index) % count($authors)]));
            }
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

    private function article(Generator $faker, Generator $fakerFr, ?string $authorId, bool $published): ArticleEntity
    {
        $title = rtrim($faker->unique()->sentence(5), '.');
        $createdAt = DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-3 years', '-1 month'));

        $article = new ArticleEntity();
        $article->setId(Uuid::uuid4());
        $article->setAuthorId(null === $authorId ? null : Uuid::fromString($authorId));
        $article->setTitle(['en' => $title, 'fr' => rtrim($fakerFr->sentence(5), '.')]);
        $article->setSlug($this->slugGenerator->generate($title)->toString());
        $article->setContent(['en' => $faker->realText(1500), 'fr' => $fakerFr->realText(1500)]);
        $article->setPublished($published);
        $article->setImageName(null);
        $article->setCreatedAt($createdAt);
        $article->setUpdatedAt($createdAt);

        return $article;
    }

    private function comment(Generator $faker, ArticleEntity $article, string $authorId): CommentEntity
    {
        $createdAt = DateTimeImmutable::createFromMutable($faker->dateTimeBetween($article->getCreatedAt()->format(DATE_ATOM), 'now'));

        $comment = new CommentEntity();
        $comment->setId(Uuid::uuid4());
        $comment->setArticle($article);
        $comment->setAuthorId(Uuid::fromString($authorId));
        $comment->setContent($faker->realText($faker->numberBetween(20, 500)));
        $comment->setCreatedAt($createdAt);
        $comment->setUpdatedAt($createdAt);

        return $comment;
    }
}
