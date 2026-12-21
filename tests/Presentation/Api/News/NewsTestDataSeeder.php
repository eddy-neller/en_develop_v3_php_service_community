<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\News;

use App\Application\News\Port\ArticleRepositoryInterface;
use App\Application\News\Port\CommentRepositoryInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\News\Model\Article;
use App\Domain\News\Model\Comment;
use App\Domain\News\ValueObject\ArticleContent;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\ArticleTitle;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\News\ValueObject\CommentContent;
use App\Domain\News\ValueObject\CommentId;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;

/**
 * Quatre articles, du plus ancien au plus récent :
 *
 * | Titre          | Auteur         | État       | Commentaires                         |
 * |----------------|----------------|------------|--------------------------------------|
 * | Orphan news    | (supprimé)     | en attente | —                                    |
 * | Summer sale    | `user_admin`   | publié     | —                                    |
 * | Site launch    | `user_moder`   | publié     | `user_member`, puis `user_member_1`  |
 * | Winter sale    | `user_moder`   | en attente | —                                    |
 *
 * L'ancre est « Site launch », traduite. Les articles publiés sont illustrés, comme l'exige
 * `Article::publish()` ; ceux en attente ne le sont pas. Les commentaires passent par le repository, qui
 * tient le compteur de l'article : il vaut donc 2 sans qu'on l'écrive.
 *
 * Deux membres sont connus ici, comme s'ils étaient arrivés par le bus : `user_moder` (« moder ») et
 * `user_member` (« member », avec citation, signature et userbar). `user_member_1` ne l'est pas.
 */
final readonly class NewsTestDataSeeder
{
    public const string ANCHOR_ID = '7b3e52b4-d65d-4c5d-8c42-1e2f4c9b6a11';

    public const string PENDING_ID = '8c4f63c5-e76e-4d6e-9d53-2f305dac7b22';

    public const string ADMIN_ARTICLE_ID = '9d5074d6-f87f-4e7f-ae64-30416ebd8c33';

    public const string ORPHAN_ID = 'ae6185e7-0980-4f80-bf75-41527fce9d44';

    public const string MEMBER_COMMENT_ID = 'bf7296f8-1a91-4091-8086-52638a0dae55';

    public const string OTHER_COMMENT_ID = 'c083a709-2ba2-41a2-9197-63749b1ebf66';

    public const string ANCHOR_IMAGE = '0123456789abcdef0123456789abcdef.png';

    public const string ADMIN_ARTICLE_IMAGE = '00112233445566778899aabbccddeeff.png';

    public const string USERBAR = 'fedcba9876543210fedcba9876543210.png';

    public function __construct(
        private ArticleRepositoryInterface $articles,
        private CommentRepositoryInterface $comments,
        private TransactionalInterface $transactional,
        private Connection $connection,
    ) {
    }

    /**
     * @param array<string, string> $userIds identifiant de compte de chaque utilisateur de test
     */
    public function seed(array $userIds): void
    {
        $this->transactional->transactional(function () use ($userIds): void {
            $this->article(self::ORPHAN_ID, null, ['en' => 'Orphan news'], false, 1);
            $this->article(self::ADMIN_ARTICLE_ID, $userIds['user_admin'], ['en' => 'Summer sale'], true, 2, self::ADMIN_ARTICLE_IMAGE);
            $this->article(self::ANCHOR_ID, $userIds['user_moder'], ['en' => 'Site launch', 'fr' => 'Lancement du site'], true, 3, self::ANCHOR_IMAGE);
            $this->article(self::PENDING_ID, $userIds['user_moder'], ['en' => 'Winter sale'], false, 4);

            $this->comment(self::MEMBER_COMMENT_ID, $userIds['user_member'], 'Great article!', 5);
            $this->comment(self::OTHER_COMMENT_ID, $userIds['user_member_1'], 'Nice reading.', 6);

            $this->member($userIds['user_moder'], 'moder', [], null);
            $this->member($userIds['user_member'], 'member', ['quote' => 'Carpe diem', 'signature' => 'Member signature'], self::USERBAR);
        });
    }

    /**
     * @param array<string, string> $title
     */
    private function article(string $id, ?string $authorId, array $title, bool $published, int $day, ?string $imageName = null): void
    {
        $createdAt = new DateTimeImmutable(sprintf('2026-01-%02d 10:00:00', $day));

        $this->articles->add(Article::reconstitute(
            id: ArticleId::fromString($id),
            authorId: null === $authorId ? null : AuthorId::fromString($authorId),
            title: ArticleTitle::fromTranslations($title),
            slug: Slug::fromString(strtolower(str_replace(' ', '-', $title['en']))),
            content: ArticleContent::fromTranslations(
                isset($title['fr']) ? ['en' => 'The site is online.', 'fr' => 'Le site est en ligne.'] : ['en' => 'Content of ' . $title['en']],
            ),
            published: $published,
            commentCount: 0,
            imageName: $imageName,
            createdAt: $createdAt,
            updatedAt: $createdAt,
        ));
    }

    private function comment(string $id, string $authorId, string $content, int $day): void
    {
        $createdAt = new DateTimeImmutable(sprintf('2026-01-%02d 10:00:00', $day));

        $this->comments->add(Comment::reconstitute(
            id: CommentId::fromString($id),
            articleId: ArticleId::fromString(self::ANCHOR_ID),
            authorId: AuthorId::fromString($authorId),
            content: CommentContent::fromString($content),
            createdAt: $createdAt,
            updatedAt: $createdAt,
        ));
    }

    /**
     * En SQL : News lit la table des membres sans dépendre de leur domaine, et ce jeu de données non
     * plus.
     *
     * @param array<string, string> $profile
     */
    private function member(string $userAccountId, string $username, array $profile, ?string $userbarName): void
    {
        $this->connection->insert('member', [
            'user_account_id' => $userAccountId,
            'username' => $username,
            'username_as_of' => '2026-01-01 10:00:00',
            'status' => 'active',
            'profile' => json_encode((object) $profile, JSON_THROW_ON_ERROR),
            'userbar_name' => $userbarName,
            'created_at' => '2026-01-01 10:00:00',
            'updated_at' => '2026-01-01 10:00:00',
        ]);
    }
}
