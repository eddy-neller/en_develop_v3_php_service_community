<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the news_article and news_comment tables.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE news_article (id UUID NOT NULL, author_id UUID DEFAULT NULL, title JSONB NOT NULL, slug VARCHAR(128) NOT NULL, content JSONB NOT NULL, published BOOLEAN DEFAULT false NOT NULL, comment_count INT DEFAULT 0 NOT NULL, image_name VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX NewsArticleAuthorIdx ON news_article (author_id)');
        $this->addSql('CREATE INDEX NewsArticlePublishedIdx ON news_article (published)');
        $this->addSql('CREATE INDEX NewsArticleCreatedAtIdx ON news_article (created_at)');
        $this->addSql('CREATE UNIQUE INDEX NewsArticleSlugUniq ON news_article (slug)');
        $this->addSql('CREATE TABLE news_comment (id UUID NOT NULL, article_id UUID NOT NULL, author_id UUID DEFAULT NULL, content TEXT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX NewsCommentArticleIdx ON news_comment (article_id)');
        $this->addSql('CREATE INDEX NewsCommentAuthorIdx ON news_comment (author_id)');
        $this->addSql('ALTER TABLE news_comment ADD CONSTRAINT FK_NEWS_COMMENT_ARTICLE FOREIGN KEY (article_id) REFERENCES news_article (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE news_comment');
        $this->addSql('DROP TABLE news_article');
    }
}
