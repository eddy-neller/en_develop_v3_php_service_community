<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the forum_category, forum_topic, forum_post and forum_member_stats tables.';
    }

    public function up(Schema $schema): void
    {
        // Les compteurs sont tenus par incréments SQL à chaque écriture : les CHECK arrêtent un
        // décrément en trop au lieu de laisser un compteur dériver. Doctrine ne décrit pas les CHECK,
        // ils n'existent donc qu'ici.
        $this->addSql('CREATE TABLE forum_category (id UUID NOT NULL, parent_id UUID DEFAULT NULL, name VARCHAR(100) NOT NULL, slug VARCHAR(128) NOT NULL, description VARCHAR(200) DEFAULT NULL, position SMALLINT NOT NULL, topic_count INT DEFAULT 0 NOT NULL, post_count INT DEFAULT 0 NOT NULL, last_post_id UUID DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id), CONSTRAINT forum_category_topic_count_check CHECK (topic_count >= 0), CONSTRAINT forum_category_post_count_check CHECK (post_count >= 0))');
        $this->addSql('CREATE INDEX ForumCategoryParentIdx ON forum_category (parent_id)');
        // Nom et slug uniques parmi les sœurs, racines comprises : sans NULLS NOT DISTINCT
        // (PostgreSQL 15+), deux racines pourraient porter le même nom, NULL n'étant égal à rien.
        // Doctrine ne sait pas décrire ces index : ils n'existent qu'ici (`CategoryEntity`).
        $this->addSql('CREATE UNIQUE INDEX ForumCategorySiblingNameUniq ON forum_category (parent_id, name) NULLS NOT DISTINCT');
        $this->addSql('CREATE UNIQUE INDEX ForumCategorySiblingSlugUniq ON forum_category (parent_id, slug) NULLS NOT DISTINCT');

        $this->addSql('CREATE TABLE forum_topic (id UUID NOT NULL, category_id UUID NOT NULL, author_id UUID DEFAULT NULL, title VARCHAR(80) NOT NULL, slug VARCHAR(128) NOT NULL, initial_post_id UUID NOT NULL, pinned BOOLEAN DEFAULT false NOT NULL, closed BOOLEAN DEFAULT false NOT NULL, post_count INT DEFAULT 0 NOT NULL, view_count INT DEFAULT 0 NOT NULL, last_post_id UUID DEFAULT NULL, last_post_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id), CONSTRAINT forum_topic_post_count_check CHECK (post_count >= 0), CONSTRAINT forum_topic_view_count_check CHECK (view_count >= 0))');
        $this->addSql('CREATE INDEX ForumTopicCategoryIdx ON forum_topic (category_id)');
        $this->addSql('CREATE INDEX ForumTopicAuthorIdx ON forum_topic (author_id)');
        $this->addSql('CREATE INDEX ForumTopicActivityIdx ON forum_topic (pinned, last_post_at)');

        $this->addSql('CREATE TABLE forum_post (id UUID NOT NULL, topic_id UUID NOT NULL, author_id UUID DEFAULT NULL, content TEXT NOT NULL, initial BOOLEAN DEFAULT false NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX ForumPostTopicCreatedIdx ON forum_post (topic_id, created_at)');
        $this->addSql('CREATE INDEX ForumPostAuthorIdx ON forum_post (author_id)');

        $this->addSql('CREATE TABLE forum_member_stats (user_account_id UUID NOT NULL, post_count INT DEFAULT 0 NOT NULL, PRIMARY KEY (user_account_id), CONSTRAINT forum_member_stats_post_count_check CHECK (post_count >= 0))');

        // RESTRICT : une catégorie qui contient encore une sous-catégorie ou un sujet ne disparaît
        // pas, même si l'application se trompait. CASCADE : un sujet part avec ses messages.
        $this->addSql('ALTER TABLE forum_category ADD CONSTRAINT FK_FORUM_CATEGORY_PARENT FOREIGN KEY (parent_id) REFERENCES forum_category (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE forum_topic ADD CONSTRAINT FK_FORUM_TOPIC_CATEGORY FOREIGN KEY (category_id) REFERENCES forum_category (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE forum_post ADD CONSTRAINT FK_FORUM_POST_TOPIC FOREIGN KEY (topic_id) REFERENCES forum_topic (id) ON DELETE CASCADE NOT DEFERRABLE');
        // Le dernier message, recalculé après chaque écriture (`ForumCounters`) : supprimé, il vide
        // le lien au lieu de bloquer la suppression. Clés déclarées ici seulement : l'ORM n'écrit
        // jamais ces colonnes, et ne doit pas les voir comme des relations.
        $this->addSql('ALTER TABLE forum_category ADD CONSTRAINT FK_FORUM_CATEGORY_LAST_POST FOREIGN KEY (last_post_id) REFERENCES forum_post (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE forum_topic ADD CONSTRAINT FK_FORUM_TOPIC_LAST_POST FOREIGN KEY (last_post_id) REFERENCES forum_post (id) ON DELETE SET NULL NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE forum_category DROP CONSTRAINT FK_FORUM_CATEGORY_LAST_POST');
        $this->addSql('ALTER TABLE forum_topic DROP CONSTRAINT FK_FORUM_TOPIC_LAST_POST');
        $this->addSql('DROP TABLE forum_member_stats');
        $this->addSql('DROP TABLE forum_post');
        $this->addSql('DROP TABLE forum_topic');
        $this->addSql('DROP TABLE forum_category');
    }
}
