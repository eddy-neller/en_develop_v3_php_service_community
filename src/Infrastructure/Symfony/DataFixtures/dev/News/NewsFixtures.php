<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\DataFixtures\dev\News;

use App\Infrastructure\Adapter\Slug\SymfonySlugGenerator;
use App\Infrastructure\Adapter\Storage\News\S3ArticleImageStorage;
use App\Infrastructure\Persistence\Doctrine\News\ArticleEntity;
use App\Infrastructure\Persistence\Doctrine\News\CommentEntity;
use App\Infrastructure\Symfony\DataFixtures\dev\Member\MemberFixtures;
use App\Infrastructure\Symfony\DataFixtures\dev\Shared\PicsumImages;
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
 * deux est publié, chacun a au moins un commentaire, et le reste se répartit au hasard. Un article
 * publié a toujours une image (`Article::publish()`) : un article sans image reste en attente.
 *
 * Les articles sont écrits à tour de rôle par `venom` et `marine`, administrateur et modératrice chez
 * identity, sauf le dernier, dont le compte a été supprimé : connecté en `marine`, on retrouve donc
 * des articles à soi. Les commentaires viennent de tous les membres de démonstration. Ce service ne
 * connaît pas les rôles (ils sont dans le jeton) : rien ne vérifie ici qu'un auteur d'article est
 * modérateur.
 *
 * Les fixtures écrivent sans passer par le repository : le compteur de chaque article est donc
 * posé ici, égal au nombre de ses commentaires. Les images sont des photos de picsum.photos
 * (`PicsumImages`), sauf pour le dernier article, qui montre un article sans image, donc en attente.
 * Picsum injoignable laisse aussi en attente les articles dont l'image n'est pas arrivée.
 */
final class NewsFixtures extends Fixture implements DependentFixtureInterface, FixtureGroupInterface
{
    private const int ARTICLE_COUNT = 15;

    private const int COMMENT_COUNT = 150;

    /**
     * Titres à trous : Faker en tire un par article et remplit `{city}`, `{company}`, `{name}` et
     * `{count}`, avec les mêmes valeurs dans les deux langues. Un modèle ne sert qu'une fois : il en
     * faut au moins `ARTICLE_COUNT`.
     */
    private const array TITLES = [
        ['en' => 'Next community meetup in {city}', 'fr' => 'Prochaine rencontre de la communauté à {city}'],
        ['en' => 'Looking back at our weekend in {city}', 'fr' => 'Retour sur notre week-end à {city}'],
        ['en' => '{count} new photos from {city} in the gallery', 'fr' => '{count} nouvelles photos de notre passage à {city} dans la galerie'],
        ['en' => '{company} becomes a partner of the site', 'fr' => '{company} devient partenaire du site'],
        ['en' => 'Behind the scenes at {company}', 'fr' => 'Dans les coulisses de l’entreprise {company}'],
        ['en' => '{company} is hiring in {city}', 'fr' => '{company} recrute à {city}'],
        ['en' => 'Interview with {name}, member of the month', 'fr' => 'Entretien avec {name}, membre du mois'],
        ['en' => '{name} joins the moderation team', 'fr' => '{name} rejoint l’équipe de modération'],
        ['en' => '{name} wins the photo contest', 'fr' => '{name} remporte le concours photo'],
        ['en' => 'The forum reaches {count} topics', 'fr' => 'Le forum atteint les {count} sujets'],
        ['en' => '{count} signatures in the guestbook, thank you!', 'fr' => '{count} signatures dans le livre d’or, merci !'],
        ['en' => 'Survey results: {count} of you voted', 'fr' => 'Résultats du sondage : vous êtes {count} à avoir voté'],
        ['en' => '{count} new songs in the jukebox', 'fr' => '{count} nouveaux morceaux dans le jukebox'],
        ['en' => 'The site gets a new look', 'fr' => 'Le site fait peau neuve'],
        ['en' => 'Private messaging is now available', 'fr' => 'La messagerie privée est disponible'],
        ['en' => 'Scheduled maintenance this weekend', 'fr' => 'Maintenance prévue ce week-end'],
        ['en' => 'Five tips to secure your account', 'fr' => 'Cinq conseils pour sécuriser votre compte'],
        ['en' => 'Our favourite projects from the portfolio', 'fr' => 'Nos projets préférés du portfolio'],
        ['en' => 'What is coming to the site next year', 'fr' => 'Ce qui arrive sur le site l’an prochain'],
        ['en' => 'New forum rules: what changes', 'fr' => 'Nouvelles règles du forum : ce qui change'],
    ];

    public function __construct(
        private readonly SymfonySlugGenerator $slugGenerator,
        private readonly PicsumImages $picsumImages,
        private readonly S3ArticleImageStorage $imageStorage,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create();
        $fakerFr = Factory::create('fr_FR');
        $authors = MemberFixtures::staffUserAccountIds();
        $commenters = MemberFixtures::userAccountIds();
        $imageNames = $this->imageNames($faker);

        /** @var list<ArticleEntity> $articles */
        $articles = [];

        for ($index = 1; $index <= self::ARTICLE_COUNT; ++$index) {
            $imageName = $imageNames['article-' . $index] ?? null;
            $article = $this->article($faker, $fakerFr, self::ARTICLE_COUNT === $index ? null : $authors[$index % count($authors)], 1 === $index % 2 && null !== $imageName);
            $article->setImageName($imageName);
            $articles[] = $article;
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
                $manager->persist($this->comment($faker, $article, $commenters[($rank + $index) % count($commenters)]));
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

    /**
     * @return array<string, string> graine => nom de l'image déposée
     */
    private function imageNames(Generator $faker): array
    {
        $sizes = [];
        for ($index = 1; $index < self::ARTICLE_COUNT; ++$index) {
            $sizes['article-' . $index] = [$faker->numberBetween(640, 1080), $faker->numberBetween(480, 960)];
        }

        return $this->picsumImages->upload($sizes, $this->imageStorage->upload(...));
    }

    private function article(Generator $faker, Generator $fakerFr, ?string $authorId, bool $published): ArticleEntity
    {
        $title = $this->title($faker, $fakerFr);
        $createdAt = DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-3 years', '-1 month'));

        $article = new ArticleEntity();
        $article->setId(Uuid::uuid4());
        $article->setAuthorId(null === $authorId ? null : Uuid::fromString($authorId));
        $article->setTitle($title);
        $article->setSlug($this->slugGenerator->generate($title['en'])->toString());
        $article->setContent(['en' => $faker->realText(1500), 'fr' => $fakerFr->realText(1500)]);
        $article->setPublished($published);
        $article->setCreatedAt($createdAt);
        $article->setUpdatedAt($createdAt);

        return $article;
    }

    /**
     * @return array{en: string, fr: string}
     */
    private function title(Generator $faker, Generator $fakerFr): array
    {
        /** @var array{en: string, fr: string} $template */
        $template = $faker->unique()->randomElement(self::TITLES);
        $values = [
            '{city}' => $fakerFr->city(),
            '{company}' => $fakerFr->company(),
            '{name}' => $fakerFr->name(),
            '{count}' => (string) $faker->numberBetween(20, 500),
        ];

        return ['en' => strtr($template['en'], $values), 'fr' => strtr($template['fr'], $values)];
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
