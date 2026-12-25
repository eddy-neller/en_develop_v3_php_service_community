<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\DataFixtures\dev\Forum;

use App\Domain\Forum\Model\Category;
use App\Domain\Forum\Model\Post;
use App\Domain\Forum\Model\Topic;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\CategoryDescription;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\CategoryName;
use App\Domain\Forum\ValueObject\CategoryPosition;
use App\Domain\Forum\ValueObject\PostContent;
use App\Domain\Forum\ValueObject\PostId;
use App\Domain\Forum\ValueObject\TopicId;
use App\Domain\Forum\ValueObject\TopicModeration;
use App\Domain\Forum\ValueObject\TopicTitle;
use App\Infrastructure\Adapter\Slug\SymfonySlugGenerator;
use App\Infrastructure\Persistence\Doctrine\Forum\DoctrineCategoryRepository;
use App\Infrastructure\Persistence\Doctrine\Forum\DoctrinePostRepository;
use App\Infrastructure\Persistence\Doctrine\Forum\DoctrineTopicRepository;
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
 * Un forum de démonstration, de la taille de celui de l'API en_develop_v2 : trois catégories
 * racines, sept sous-catégories, trente sujets rangés dans les deux niveaux, environ deux cents
 * messages. Quelques sujets sont épinglés, un sur cinq environ est fermé.
 *
 * Les fixtures écrivent **par les repositories**, et non par l'ORM : ce sont eux qui tiennent, en
 * SQL, les compteurs des catégories, des sujets et des membres, et les derniers messages. Les poser
 * à la main, c'était les recalculer ici, avec le risque d'un écart que rien ne signalerait.
 *
 * Les membres de démonstration écrivent à tour de rôle.
 */
final class ForumFixtures extends Fixture implements DependentFixtureInterface, FixtureGroupInterface
{
    /**
     * Racine => [description, sous-catégorie => description].
     */
    private const array TREE = [
        'Games' => ['Everything about video games.', [
            'PC' => 'Desktops, laptops and their games.',
            'Consoles' => 'Home and handheld consoles.',
            'Retro' => 'Old machines, old games.',
        ]],
        'Development' => ['Code, tools and craft.', [
            'PHP' => 'Symfony, API Platform and friends.',
            'JavaScript' => 'Front end and Node.',
        ]],
        'Community' => ['Life of the site.', [
            'Introductions' => 'Say hello.',
            'Off-topic' => 'Anything else.',
        ]],
    ];

    /**
     * Catégorie => modèles de titres, que Faker complète. Chacun contient au moins un champ `{{…}}` :
     * c'est lui qui rend uniques deux sujets tirés du même modèle.
     */
    private const array TOPIC_TITLES = [
        'Games' => ['Which games are you waiting for in {{monthName}}?', 'Game night in {{city}}, who is in?'],
        'PC' => ['Games crash to desktop since the {{monthName}} update', 'Driver {{semver}} makes everything stutter', 'LAN party in {{city}}'],
        'Consoles' => ['Console freezing since the {{monthName}} update', 'Looking for co-op players around {{city}}'],
        'Retro' => ['Retro gaming fair in {{city}}, who is going?', 'Found an old arcade cabinet in {{city}}'],
        'Development' => ['{{company}} is looking for a developer', 'Tech conference in {{city}}: your feedback'],
        'PHP' => ['Upgrading to {{semver}} broke my tests', 'Symfony meetup in {{city}}', 'My worker stops every night since {{monthName}}'],
        'JavaScript' => ['Build fails since version {{semver}}', 'Looking for a front end mentor in {{city}}'],
        'Community' => ['Members meetup in {{city}}', 'Thank you {{firstName}} for the help!'],
        'Introductions' => ['Hello from {{city}}!', 'Hi, I am {{firstName}}', '{{firstName}} from {{city}}, nice to meet you'],
        'Off-topic' => ['Any good restaurant in {{city}}?', 'Moving to {{city}}, any advice?', 'What are you reading in {{monthName}}?'],
    ];

    private const int TOPIC_COUNT = 30;

    private const int REPLY_COUNT = 170;

    public function __construct(
        private readonly DoctrineCategoryRepository $categories,
        private readonly DoctrineTopicRepository $topics,
        private readonly DoctrinePostRepository $posts,
        private readonly SymfonySlugGenerator $slugGenerator,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create();
        $authors = MemberFixtures::userAccountIds();
        $categories = $this->loadCategories();

        // Au moins un sujet par catégorie, puis le reste au hasard.
        $topicCategories = array_keys($categories);
        for ($index = count($categories); $index < self::TOPIC_COUNT; ++$index) {
            $topicCategories[] = $faker->randomElement(array_keys($categories));
        }

        // Les réponses se répartissent au hasard ; certains sujets n'en ont aucune.
        $replyCounts = array_fill(0, self::TOPIC_COUNT, 0);
        for ($index = 0; $index < self::REPLY_COUNT; ++$index) {
            ++$replyCounts[$faker->numberBetween(0, self::TOPIC_COUNT - 1)];
        }

        foreach ($topicCategories as $rank => $categoryId) {
            $this->loadTopic($faker, $categoryId, $categories[$categoryId], $authors, $rank, $replyCounts[$rank]);
        }

        $manager->clear();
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
     * @return array<string, key-of<self::TOPIC_TITLES>> identifiant => nom, des dix catégories
     */
    private function loadCategories(): array
    {
        $now = new DateTimeImmutable('-3 years');
        $ids = [];
        $rootPosition = 0;

        foreach (self::TREE as $name => [$description, $children]) {
            $root = $this->category(null, $name, $description, ++$rootPosition, $now);
            $ids[$root->getId()->toString()] = $name;
            $childPosition = 0;

            foreach ($children as $childName => $childDescription) {
                $child = $this->category($root, $childName, $childDescription, ++$childPosition, $now);
                $ids[$child->getId()->toString()] = $childName;
            }
        }

        return $ids;
    }

    private function category(?Category $parent, string $name, string $description, int $position, DateTimeImmutable $now): Category
    {
        $category = Category::create(
            id: CategoryId::fromString(Uuid::uuid4()->toString()),
            parent: $parent,
            name: CategoryName::fromString($name),
            slug: $this->slugGenerator->generate($name),
            description: CategoryDescription::fromString($description),
            position: CategoryPosition::fromInt($position),
            now: $now,
        );
        $this->categories->add($category);

        return $category;
    }

    /**
     * @param key-of<self::TOPIC_TITLES> $categoryName
     * @param list<string>               $authors
     */
    private function loadTopic(Generator $faker, string $categoryId, string $categoryName, array $authors, int $rank, int $replyCount): void
    {
        $title = $faker->unique()->parse($faker->randomElement(self::TOPIC_TITLES[$categoryName]));
        $openedAt = DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-2 years', '-1 month'));
        $topicId = TopicId::fromString(Uuid::uuid4()->toString());
        $initialPostId = PostId::fromString(Uuid::uuid4()->toString());
        $authorId = AuthorId::fromString($authors[$rank % count($authors)]);

        $topic = Topic::open($topicId, CategoryId::fromString($categoryId), $authorId, TopicTitle::fromString($title), $this->slugGenerator->generate($title), $initialPostId, $openedAt);
        $this->topics->open($topic, Post::writeInitial($initialPostId, $topicId, $authorId, $this->content($faker), $openedAt));

        $repliedAt = [];
        for ($index = 0; $index < $replyCount; ++$index) {
            $repliedAt[] = DateTimeImmutable::createFromMutable($faker->dateTimeBetween($openedAt->format(DATE_ATOM), 'now'));
        }

        sort($repliedAt);

        foreach ($repliedAt as $index => $date) {
            $this->posts->add(Post::reply(
                PostId::fromString(Uuid::uuid4()->toString()),
                $topicId,
                AuthorId::fromString($authors[($rank + $index + 1) % count($authors)]),
                $this->content($faker),
                $date,
            ));
        }

        $moderations = [];
        if (0 === $rank % 10) {
            $moderations[] = TopicModeration::Pin;
        }

        if (3 === $rank % 5) {
            $moderations[] = TopicModeration::Close;
        }

        foreach ($moderations as $moderation) {
            $topic->moderate($moderation, $openedAt);
        }

        if ([] !== $moderations) {
            $this->topics->save($topic);
        }
    }

    private function content(Generator $faker): PostContent
    {
        return PostContent::fromString($faker->realText($faker->numberBetween(20, 600)));
    }
}
